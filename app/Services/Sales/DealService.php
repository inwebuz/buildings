<?php

namespace App\Services\Sales;

use App\Enums\ContractStatus;
use App\Enums\DealStage;
use App\Enums\LeadStatus;
use App\Enums\StaffRole;
use App\Enums\UnitStatus;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that changes unit statuses.
 *
 * Lock order is always deal first, then units by id, then the contract, so parallel requests cannot deadlock.
 */
class DealService
{
    /** @param  list<int>  $unitIds */
    public function open(User $user, Client $client, array $unitIds, CarbonInterface $until, ?Lead $lead = null, ?string $comment = null): Deal
    {
        $this->authorize($user->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Manager));
        $this->authorize($client->isVisibleTo($user) && ($lead === null || $lead->isVisibleTo($user)));
        $this->assertDeadline($user, $until);
        $unitIds = array_values(array_unique($unitIds));

        // An overdue hold must not block a new buyer until the scheduler comes round.
        Reservation::query()->expired()->whereIn('unit_id', $unitIds)->pluck('deal_id')->unique()->each($this->expire(...));

        return DB::transaction(function () use ($user, $client, $unitIds, $until, $lead, $comment): Deal {
            $units = Unit::query()->whereKey($unitIds)->orderBy('id')->lockForUpdate()->get();
            if ($units->isEmpty() || $units->count() !== count($unitIds)) {
                $this->fail('Помещение не найдено.');
            }
            foreach ($units as $unit) {
                if ($unit->status !== UnitStatus::Free) {
                    $this->fail($unit->title().' уже не свободно. Обновите страницу.');
                }
                if ($unit->price === null) {
                    $this->fail($unit->title().': не указана цена.');
                }
            }
            if ($units->pluck('currency')->unique()->count() > 1) {
                $this->fail('В одной сделке цены должны быть в одной валюте.');
            }

            $deal = Deal::query()->create([
                'client_id' => $client->id,
                'manager_id' => $client->manager_id,
                'lead_id' => $lead?->id,
                'stage' => DealStage::Reserved,
                'currency' => $units->first()->currency,
                'comment' => $comment,
            ]);
            foreach ($units as $unit) {
                $deal->units()->attach($unit, ['price' => $unit->price]);
                $deal->reservations()->create(['unit_id' => $unit->id, 'active_unit_id' => $unit->id, 'expires_at' => $until]);
            }
            $this->setStatus($units, UnitStatus::Reserved);
            $lead?->update(['status' => LeadStatus::Converted, 'client_id' => $client->id, 'manager_id' => $client->manager_id]);
            Activity::record($deal, 'deal_opened', $user, 'До '.$until->format('d.m.Y H:i'));

            return $deal;
        });
    }

    public function extend(User $user, Deal $deal, CarbonInterface $until): void
    {
        $this->assertDeadline($user, $until);
        $this->change($user, $deal, [DealStage::Reserved], function (Deal $deal) use ($user, $until): void {
            $this->assertNotExpired($deal);
            $deal->reservations()->active()->update(['expires_at' => $until]);
            Activity::record($deal, 'extended', $user, 'До '.$until->format('d.m.Y H:i'));
        });
    }

    /** From here on the hold has no deadline. */
    public function startPaperwork(User $user, Deal $deal): void
    {
        $this->change($user, $deal, [DealStage::Reserved], function (Deal $deal, Collection $units) use ($user): void {
            $this->assertNotExpired($deal);
            $deal->reservations()->active()->update(['expires_at' => null]);
            $deal->update(['stage' => DealStage::Processing]);
            $this->setStatus($units, UnitStatus::Processing);
            Activity::record($deal, 'processing', $user);
        });
    }

    /** Called when the contract is signed. */
    public function complete(User $user, Deal $deal): void
    {
        $this->authorize($this->isHead($user));
        $this->change($user, $deal, [DealStage::Processing], function (Deal $deal, Collection $units) use ($user): void {
            if (! $deal->activeContract()->where('status', ContractStatus::Signed)->exists()) {
                $this->fail('Сначала подпишите договор.');
            }
            $deal->update(['stage' => DealStage::Won, 'closed_at' => now()]);
            $this->setStatus($units, UnitStatus::Sold);
            Activity::record($deal, 'won', $user);
        });
    }

    /** A manager can drop a booking; once paperwork has started it takes the head of sales. */
    public function cancel(User $user, Deal $deal, string $reason): void
    {
        $this->change($user, $deal, [DealStage::Reserved, DealStage::Processing], function (Deal $deal, Collection $units) use ($user, $reason): void {
            $this->authorize($deal->stage === DealStage::Reserved || $this->isHead($user));
            $this->release($deal, $units, $reason);
            Activity::record($deal, 'lost', $user, $reason);
        });
    }

    /** Cancels a finished sale together with its signed contract. Money already received is refunded separately. */
    public function terminate(User $user, Deal $deal, string $reason): void
    {
        $this->authorize($this->isHead($user));
        $this->change($user, $deal, [DealStage::Won], function (Deal $deal, Collection $units) use ($user, $reason): void {
            $this->release($deal, $units, $reason);
            Activity::record($deal, 'terminated', $user, $reason);
        });
    }

    /** Releases overdue bookings. Returns the number of closed deals. */
    public function expireOverdue(): int
    {
        return Reservation::query()->expired()->distinct()->pluck('deal_id')
            ->filter(fn (int $dealId): bool => $this->expire($dealId))->count();
    }

    public function withdraw(User $user, Unit $unit): void
    {
        $this->switchAvailability($user, $unit, UnitStatus::Free, UnitStatus::Unavailable, 'withdrawn');
    }

    public function returnToSale(User $user, Unit $unit): void
    {
        $this->switchAvailability($user, $unit, UnitStatus::Unavailable, UnitStatus::Free, 'returned');
    }

    public function maxDeadline(User $user): CarbonInterface
    {
        return now()->addDays(config('sales.reservation_days.'.($this->isHead($user) ? 'sales_head' : 'manager')))->endOfDay();
    }

    private function expire(int $dealId): bool
    {
        return DB::transaction(function () use ($dealId): bool {
            $deal = Deal::query()->lockForUpdate()->findOrFail($dealId);
            $units = $this->lockUnits($deal);
            // The manager may have extended the booking while we were waiting for the lock.
            if ($deal->stage !== DealStage::Reserved || ! $deal->reservations()->expired()->exists()) {
                return false;
            }
            $this->release($deal, $units, 'Срок брони истёк');
            Activity::record($deal, 'expired', null);

            return true;
        });
    }

    /** @param  list<DealStage>  $from */
    private function change(User $user, Deal $deal, array $from, callable $callback): void
    {
        $this->authorize($user->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Manager) && $deal->isVisibleTo($user));

        DB::transaction(function () use ($deal, $from, $callback): void {
            $locked = Deal::query()->lockForUpdate()->findOrFail($deal->getKey());
            if (! in_array($locked->stage, $from, true)) {
                $this->fail('Сделка уже изменилась: '.$locked->stage->getLabel().'. Обновите страницу.');
            }
            $callback($locked, $this->lockUnits($locked));
        });
        $deal->refresh();
    }

    private function lockUnits(Deal $deal): Collection
    {
        return Unit::query()->whereIn('id', $deal->reservations()->active()->select('unit_id'))->orderBy('id')->lockForUpdate()->get();
    }

    private function release(Deal $deal, Collection $units, string $reason): void
    {
        $contract = $deal->activeContract()->lockForUpdate()->first();
        $contract?->update([
            'status' => $contract->status === ContractStatus::Signed ? ContractStatus::Terminated : ContractStatus::Annulled,
            'active_deal_id' => null, 'closed_at' => now(), 'close_reason' => $reason,
        ]);
        $deal->reservations()->active()->update(['active_unit_id' => null, 'released_at' => now()]);
        $deal->update(['stage' => DealStage::Lost, 'lost_reason' => $reason, 'closed_at' => now()]);
        $this->setStatus($units, UnitStatus::Free);
    }

    private function switchAvailability(User $user, Unit $unit, UnitStatus $from, UnitStatus $to, string $event): void
    {
        $this->authorize($this->isHead($user));
        DB::transaction(function () use ($user, $unit, $from, $to, $event): void {
            $locked = Unit::query()->lockForUpdate()->findOrFail($unit->getKey());
            if ($locked->status !== $from) {
                $this->fail($locked->title().': '.mb_strtolower($locked->status->getLabel()).'. Обновите страницу.');
            }
            $this->setStatus([$locked], $to);
            Activity::record($locked, $event, $user);
        });
    }

    private function setStatus(iterable $units, UnitStatus $status): void
    {
        foreach ($units as $unit) {
            $unit->forceFill(['status' => $status])->save();
        }
    }

    private function assertNotExpired(Deal $deal): void
    {
        if ($deal->reservations()->expired()->exists()) {
            $this->fail('Срок брони истёк. Забронируйте помещение заново.');
        }
    }

    private function assertDeadline(User $user, CarbonInterface $until): void
    {
        if ($until->isPast() || $until->greaterThan($this->maxDeadline($user))) {
            $this->fail('Срок брони должен быть в будущем и не позже '.$this->maxDeadline($user)->format('d.m.Y').'.');
        }
    }

    private function isHead(User $user): bool
    {
        return $user->isStaff(StaffRole::Admin, StaffRole::SalesHead);
    }

    private function authorize(bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException('Недостаточно прав.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['deal' => $message]);
    }
}

<?php

namespace Database\Seeders;

use App\Enums\DealStage;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Enums\UnitStatus;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Project;
use App\Models\User;
use App\Services\Sales\ContractService;
use App\Services\Sales\DealService;
use App\Services\Sales\PaymentService;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Gives every booked or sold demo unit a fictional buyer and a real deal. Safe to repeat. */
class DemoSalesSeeder extends Seeder
{
    public function run(DealService $deals): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Демо-данные доступны только локально.');
        }

        $manager = User::query()->where('email', StaffRole::Manager->value.'@buildings.test')->firstOrFail();
        $head = User::query()->where('email', StaffRole::SalesHead->value.'@buildings.test')->firstOrFail();
        $clients = [];
        for ($i = 1; $i <= 12; $i++) {
            $clients[] = Client::query()->firstOrCreate(
                ['phone' => sprintf('+9980000000%02d', $i)],
                ['name' => "Демо-клиент $i", 'manager_id' => $manager->id],
            );
            // Obviously invented documents: a contract cannot be made without them.
            $clients[$i - 1]->update(['passport' => sprintf('XX%07d', $i), 'address' => 'Демо-город, улица Примерная, '.$i]);
        }

        $units = Project::query()->where('slug', 'demo')->firstOrFail()->units()
            ->whereIn('status', [UnitStatus::Reserved, UnitStatus::Processing, UnitStatus::Sold])
            ->whereDoesntHave('activeReservation')->orderBy('units.id')->get();

        foreach ($units as $index => $unit) {
            $target = $unit->status;
            $unit->forceFill(['status' => UnitStatus::Free])->save();
            $deal = $deals->open($manager, $clients[$index % 12], [$unit->id], now()->addDays(1 + $index % 6)->endOfDay());
            if ($target !== UnitStatus::Reserved) {
                $deals->startPaperwork($manager, $deal);
            }
            if ($target === UnitStatus::Sold) {
                $this->sell($deal, $head, $index);
            }
        }

        // Sales made before contracts existed.
        $old = Deal::query()->where('stage', DealStage::Won)->whereIn('client_id', array_column($clients, 'id'))->whereDoesntHave('contracts')->orderBy('id')->get();
        foreach ($old as $index => $deal) {
            $deal->update(['stage' => DealStage::Processing]);
            $this->sell($deal, $head, $index);
        }
    }

    /** A signed contract up to half a year old with its payments. Every fifth buyer is late. */
    private function sell(Deal $deal, User $head, int $index): void
    {
        $contracts = app(ContractService::class);
        $date = today()->subDays(10 + $index * 17 % 170);
        $contract = $contracts->draft($head, $deal, [
            'currency' => $deal->currency, 'date' => $date->toDateString(), 'first_due' => $date->toDateString(), 'adjustment' => 0,
            'months' => $months = [0, 12, 24, 36][$index % 4],
            'down_payment' => $months ? intdiv($deal->total() * 3, 1000) * 100 : null,
        ]);
        $contracts->sign($head, $contract);
        // Reports look at the signing date, so the demo spreads it over the past months.
        $contract->update(['signed_at' => $date->copy()->setTime(12, 0)]);
        $deal->refresh()->update(['closed_at' => $contract->signed_at]);

        $accountant = User::query()->where('email', StaffRole::Accountant->value.'@buildings.test')->firstOrFail();
        $due = $contract->schedule()->where('due_on', '<', today()->toDateString())->get();
        foreach ($index % 5 === 4 ? $due->slice(0, -1) : $due as $item) {
            app(PaymentService::class)->receive($accountant, $contract, [
                'amount' => $item->amount, 'currency' => $contract->currency, 'paid_on' => $item->due_on->toDateString(),
                'method' => PaymentMethod::Bank, 'document' => 'Д-'.$contract->id.'/'.$item->number,
            ]);
        }
    }
}

<?php

namespace App\Services\Sales;

use App\Enums\LeadStatus;
use App\Models\Client;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeadService
{
    /** Two managers may press the button together; only the first gets the lead. */
    public function take(User $user, Lead $lead): void
    {
        $taken = Lead::query()->whereKey($lead->getKey())->whereNull('manager_id')
            ->update(['manager_id' => $user->id, 'status' => LeadStatus::InProgress]);
        $lead->refresh();
        if ($taken === 0) {
            throw ValidationException::withMessages(['lead' => 'Заявку уже взял другой сотрудник.']);
        }
    }

    /** Finds the client by phone or creates one. */
    public function toClient(User $user, Lead $lead): Client
    {
        return DB::transaction(function () use ($user, $lead): Client {
            $lead = Lead::query()->lockForUpdate()->findOrFail($lead->getKey());
            $client = $lead->client ?? Client::query()->where('phone', $lead->phone)->first();
            if ($client && ! $client->isVisibleTo($user)) {
                throw ValidationException::withMessages(['lead' => 'Клиент с этим телефоном закреплён за другим менеджером. Обратитесь к руководителю продаж.']);
            }
            $client ??= Client::query()->create(['name' => $lead->name, 'phone' => $lead->phone, 'manager_id' => $lead->manager_id ?? $user->id]);
            $lead->update([
                'client_id' => $client->id,
                'manager_id' => $client->manager_id,
                'status' => $lead->status === LeadStatus::New ? LeadStatus::InProgress : $lead->status,
            ]);

            return $client;
        });
    }
}

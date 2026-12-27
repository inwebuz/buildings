<?php

namespace App\Http\Controllers;

use App\Enums\LeadSource;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Unit;
use App\Support\Phone;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LeadController extends Controller
{
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail): void {
                if (Phone::normalize($value) === null) {
                    $fail(__('site.form.phone_error'));
                }
            }],
            'message' => ['nullable', 'string', 'max:1000'],
            'project_id' => ['nullable', 'integer'],
            'unit_id' => ['nullable', 'integer'],
        ], [
            'name.required' => __('site.form.name_error'),
            'phone.required' => __('site.form.phone_error'),
        ]);

        // The hidden field is filled in by bots only. They get the usual answer.
        if (blank($request->input('website'))) {
            $this->save($data);
        }

        return $request->expectsJson()
            ? response()->json(['message' => __('site.form.sent')], 201)
            : redirect()->to(url()->previous().'#lead')->with('lead_sent', true);
    }

    private function save(array $data): void
    {
        $unit = Unit::query()->with('block')->whereHas('block.project', fn ($query) => $query->published())->find($data['unit_id'] ?? null);
        $project = $unit?->block->project_id ?? Project::query()->published()->whereKey($data['project_id'] ?? null)->value('id');
        $values = [
            'phone' => Phone::normalize($data['phone']),
            'unit_id' => $unit?->id,
            'project_id' => $project,
            'source' => LeadSource::Site,
        ];

        // A second press of the button must not give managers a second lead.
        if (Lead::query()->where($values)->where('created_at', '>', now()->subMinutes(10))->exists()) {
            return;
        }

        Lead::query()->create([...$values, 'name' => $data['name'], 'message' => $data['message'] ?? null, 'locale' => app()->getLocale()]);
    }
}

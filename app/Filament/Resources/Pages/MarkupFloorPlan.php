<?php

namespace App\Filament\Resources\Pages;

use App\Enums\OpeningType;
use App\Enums\RoomKind;
use App\Enums\UnitType;
use App\Filament\Resources\FloorPlanResource;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MarkupFloorPlan extends Page
{
    use InteractsWithRecord;

    protected static string $resource = FloorPlanResource::class;

    protected string $view = 'filament.markup-floor-plan';

    protected Width|string|null $maxContentWidth = Width::Full;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->authorizeUpdate();
    }

    public function getTitle(): string
    {
        return 'Разметка: '.$this->record->name;
    }

    /** @return array{ok: bool, message: string} */
    public function saveGeometry(array $geometry, ?float $metersPerPixel = null): array
    {
        $this->authorizeUpdate();

        if ($metersPerPixel !== null && ($metersPerPixel <= 0 || $metersPerPixel > 10)) {
            return ['ok' => false, 'message' => 'Неверный масштаб.'];
        }

        try {
            $this->record->saveGeometry($geometry, $metersPerPixel);
        } catch (ValidationException $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        }

        return ['ok' => true, 'message' => 'Сохранено'];
    }

    protected function getViewData(): array
    {
        return ['editor' => [
            'geometry' => $this->record->geometry,
            'metersPerPixel' => $this->record->meters_per_pixel,
            'image' => $this->record->image ? Storage::disk('public')->url($this->record->image) : null,
            'types' => collect(UnitType::cases())->mapWithKeys(fn (UnitType $type): array => [$type->value => $type->getLabel()]),
            'rooms' => collect(RoomKind::cases())->mapWithKeys(fn (RoomKind $kind): array => [$kind->value => $kind->getLabel()]),
            'openings' => collect(OpeningType::cases())->mapWithKeys(fn (OpeningType $type): array => [$type->value => $type->getLabel()]),
        ]];
    }

    private function authorizeUpdate(): void
    {
        abort_unless(FloorPlanResource::canEdit($this->record), 403);
    }
}

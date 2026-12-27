<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Pages\ManageFloorPlans;
use App\Filament\Resources\Pages\MarkupFloorPlan;
use App\Models\FloorPlan;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FloorPlanResource extends Resource
{
    protected static ?string $model = FloorPlan::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $modelLabel = 'план этажа';

    protected static ?string $pluralModelLabel = 'Планы этажей';

    protected static string|\UnitEnum|null $navigationGroup = 'Каталог';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('project_id')->label('Проект')->options(fn (): array => BlockResource::projects())->required()
                ->disabled(fn (?FloorPlan $record): bool => $record?->floors()->exists() ?? false),
            TextInput::make('name')->label('Название')->required()->maxLength(255),
            FileUpload::make('image')->label('Чертёж')->helperText('PNG, JPG или WebP. PDF и DWG сначала сохраните как картинку.')
                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->disk('public')->directory('floor-plans')->visibility('public')
                ->preventFilePathTampering()->maxSize(20480)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('project.name')->label('Проект'),
            TextColumn::make('name')->label('План')->searchable(),
            TextColumn::make('shapes')->label('Контуров')->state(fn (FloorPlan $record): int => count($record->geometry['units'] ?? [])),
            TextColumn::make('layouts')->label('С комнатами')->state(fn (FloorPlan $record): int => count(array_filter(array_column($record->geometry['units'] ?? [], 'layout')))),
            TextColumn::make('floors_count')->label('Этажей')->counts('floors'),
        ])->recordActions([
            Action::make('markup')->label('Разметить')->icon(Heroicon::OutlinedPencilSquare)
                ->authorize('update')
                ->url(fn (FloorPlan $record): string => self::getUrl('markup', ['record' => $record])),
            EditAction::make(),
            DeleteAction::make(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFloorPlans::route('/'),
            'markup' => MarkupFloorPlan::route('/{record}/markup'),
        ];
    }
}

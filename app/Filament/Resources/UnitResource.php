<?php

namespace App\Filament\Resources;

use App\Enums\Currency;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Filament\Resources\Pages\ManageUnits;
use App\Models\Block;
use App\Models\Unit;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $modelLabel = 'помещение';

    protected static ?string $pluralModelLabel = 'Помещения';

    protected static string|\UnitEnum|null $navigationGroup = 'Каталог';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('number')->label('Номер')->required()->maxLength(20)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Unit $record): Unique => $rule
                    ->where('block_id', $record->block_id)->where('type', $record->type->value)),
            TextInput::make('rooms')->label('Комнат')->integer()->minValue(0)->maxValue(20),
            TextInput::make('area')->label('Площадь, м²')->numeric()->minValue(0.1)->maxValue(99999)->required(),
            TextInput::make('living_area')->label('Жилая площадь, м²')->numeric()->minValue(0)->maxValue(99999),
            TextInput::make('price')->label('Цена за помещение')->numeric()->minValue(0)->maxValue(1_000_000_000_000)
                ->formatStateUsing(fn (?int $state): int|float|null => $state === null ? null : $state / Currency::MINOR_UNITS)
                ->dehydrateStateUsing(fn (mixed $state): ?int => filled($state) ? (int) round((float) $state * Currency::MINOR_UNITS) : null),
            Select::make('currency')->label('Валюта')->options(Currency::class)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['block.project', 'floor']))->columns([
            TextColumn::make('block.project.name')->label('Проект')->toggleable(),
            TextColumn::make('block.name')->label('Блок'),
            TextColumn::make('entrance')->label('Подъезд'),
            TextColumn::make('floor.number')->label('Этаж'),
            TextColumn::make('number')->label('Номер')->searchable(),
            TextColumn::make('type')->label('Тип'),
            TextColumn::make('rooms')->label('Комнат')->sortable(),
            TextColumn::make('area')->label('Площадь, м²')->sortable(),
            TextColumn::make('price')->label('Цена')->state(fn (Unit $record): ?string => $record->formattedPrice())->sortable(),
            TextColumn::make('status')->label('Статус')->badge(),
        ])->defaultSort('id')->filters([
            SelectFilter::make('block_id')->label('Блок')->options(fn (): array => Block::query()->with('project')->get()
                ->mapWithKeys(fn (Block $block): array => [$block->id => $block->project->name.' · '.$block->name])->all()),
            SelectFilter::make('status')->label('Статус')->options(UnitStatus::class),
            SelectFilter::make('type')->label('Тип')->options(UnitType::class),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUnits::route('/')];
    }
}

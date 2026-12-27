<?php

namespace App\Filament\Resources;

use App\Enums\Currency;
use App\Filament\Resources\Pages\ManageBlocks;
use App\Models\Block;
use App\Models\Project;
use App\Services\Catalog\BlockGenerator;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

class BlockResource extends Resource
{
    protected static ?string $model = Block::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $modelLabel = 'блок';

    protected static ?string $pluralModelLabel = 'Блоки';

    protected static string|\UnitEnum|null $navigationGroup = 'Каталог';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('project_id')->label('Проект')->options(fn (): array => self::projects())->required()
                ->disabled(fn (?Block $record): bool => $record?->floors()->exists() ?? false),
            TextInput::make('name')->label('Название или номер')->required()->maxLength(50)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, callable $get): Unique => $rule->where('project_id', $get('project_id'))),
            TextInput::make('position_x')->label('Положение X, м')->numeric()->minValue(-5000)->maxValue(5000)->default(0)->required(),
            TextInput::make('position_y')->label('Положение Y, м')->numeric()->minValue(-5000)->maxValue(5000)->default(0)->required(),
            TextInput::make('rotation')->label('Поворот, градусы')->numeric()->minValue(-360)->maxValue(360)->default(0)->required(),
            TextInput::make('floor_height')->label('Высота этажа, м')->numeric()->minValue(2)->maxValue(10)->default(3)->required(),
            TextInput::make('sort')->label('Порядок')->integer()->minValue(0)->default(0)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('project.name')->label('Проект'),
            TextColumn::make('name')->label('Блок')->searchable(),
            TextColumn::make('floors_count')->label('Этажей')->counts('floors'),
            TextColumn::make('units_count')->label('Помещений')->counts('units'),
        ])->filters([
            SelectFilter::make('project_id')->label('Проект')->options(fn (): array => self::projects()),
        ])->recordActions([
            self::generateAction(),
            EditAction::make(),
            ActionGroup::make([self::clearAction(), DeleteAction::make()]),
        ]);
    }

    private static function generateAction(): Action
    {
        return Action::make('generate')->label('Создать этажи')->icon(Heroicon::OutlinedSquares2x2)
            ->authorize('update')
            ->visible(fn (Block $record): bool => ! $record->floors()->exists())
            ->modalDescription('Помещения появятся по контурам на планах. Нумерация идёт по подъездам, снизу вверх.')
            ->schema([
                Select::make('currency')->label('Валюта цен')->options(Currency::class)->default(Currency::UZS)->required(),
                Repeater::make('ranges')->label('Этажи')->addActionLabel('Добавить группу этажей')->columns(4)->minItems(1)->schema([
                    TextInput::make('from')->label('С этажа')->integer()->minValue(-10)->maxValue(200)->required(),
                    TextInput::make('to')->label('По этаж')->integer()->minValue(-10)->maxValue(200)->required(),
                    Select::make('floor_plan_id')->label('План')->required()
                        ->options(fn (Block $record): array => $record->project->floorPlans()->whereNotNull('geometry')->pluck('name', 'id')->all()),
                    TextInput::make('price_per_meter')->label('Цена за м²')->numeric()->minValue(0)->maxValue(1_000_000_000_000),
                ]),
            ])
            ->action(function (Block $record, array $data, Action $action): void {
                $ranges = array_map(fn (array $range): array => [
                    'from' => (int) $range['from'],
                    'to' => (int) $range['to'],
                    'floor_plan_id' => (int) $range['floor_plan_id'],
                    'price_per_meter' => filled($range['price_per_meter']) ? (int) round($range['price_per_meter'] * Currency::MINOR_UNITS) : null,
                ], array_values($data['ranges']));
                $currency = $data['currency'] instanceof Currency ? $data['currency'] : Currency::from($data['currency']);
                self::attempt($action, function () use ($record, $ranges, $currency): string {
                    return 'Создано помещений: '.app(BlockGenerator::class)->generate($record, $ranges, $currency);
                });
            });
    }

    private static function clearAction(): Action
    {
        return Action::make('clear')->label('Удалить этажи')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->authorize('update')
            ->visible(fn (Block $record): bool => $record->floors()->exists())
            ->requiresConfirmation()
            ->modalDescription('Будут удалены все этажи и помещения блока вместе с ценами. Отменить это нельзя.')
            ->action(fn (Block $record, Action $action) => self::attempt($action, function () use ($record): string {
                app(BlockGenerator::class)->clear($record);

                return 'Этажи удалены';
            }));
    }

    private static function attempt(Action $action, callable $callback): void
    {
        try {
            Notification::make()->success()->title($callback())->send();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }
    }

    public static function projects(): array
    {
        return Project::query()->orderBy('sort')->get()->pluck('name', 'id')->all();
    }

    public static function getPages(): array
    {
        return ['index' => ManageBlocks::route('/')];
    }
}

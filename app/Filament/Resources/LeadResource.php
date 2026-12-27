<?php

namespace App\Filament\Resources;

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Filament\Concerns\ReportsErrors;
use App\Filament\Pages\Chessboard;
use App\Filament\Resources\Pages\ManageLeads;
use App\Filament\SalesResource;
use App\Models\Lead;
use App\Services\Sales\LeadService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class LeadResource extends SalesResource
{
    use ReportsErrors;

    protected static ?string $model = Lead::class;

    protected static ?string $modelLabel = 'заявка';

    protected static ?string $pluralModelLabel = 'Заявки';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $count = self::getEloquentQuery()->where('status', LeadStatus::New)->count();

        return $count ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Имя')->required()->maxLength(255),
            ClientResource::phoneField(),
            Select::make('source')->label('Источник')->options(LeadSource::class)->default(LeadSource::Call)->required(),
            Textarea::make('message')->label('Комментарий')->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['unit.block.project', 'project', 'manager']))->columns([
            TextColumn::make('created_at')->label('Создана')->dateTime('d.m.Y H:i')->sortable(),
            TextColumn::make('name')->label('Имя')->searchable(),
            TextColumn::make('phone')->label('Телефон')->searchable(),
            TextColumn::make('unit')->label('Помещение')->state(fn (Lead $record): ?string => $record->unit
                ? $record->unit->block->project->name.', '.$record->unit->block->name.', '.$record->unit->title() : $record->project?->name),
            TextColumn::make('locale')->label('Язык')->formatStateUsing(fn (string $state): string => strtoupper($state))->placeholder('—'),
            TextColumn::make('source')->label('Источник'),
            TextColumn::make('status')->label('Статус')->badge(),
            TextColumn::make('manager.name')->label('Менеджер')->placeholder('Не назначен'),
        ])->defaultSort('id', 'desc')->filters([
            SelectFilter::make('status')->label('Статус')->options(LeadStatus::class),
        ])->recordActions([
            Action::make('take')->label('Взять')->icon(Heroicon::OutlinedHandRaised)->authorize('update')
                ->visible(fn (Lead $record): bool => $record->manager_id === null)
                ->action(fn (Lead $record, Action $action) => self::attempt($action, fn () => app(LeadService::class)->take(auth()->user(), $record), 'Заявка ваша')),
            Action::make('book')->label('К брони')->icon(Heroicon::OutlinedSquares2x2)->authorize('update')
                ->visible(fn (Lead $record): bool => in_array($record->status, [LeadStatus::New, LeadStatus::InProgress], true))
                ->action(function (Lead $record, Action $action) {
                    self::attempt($action, fn () => app(LeadService::class)->toClient(auth()->user(), $record), 'Клиент готов, выберите помещение');

                    return redirect(Chessboard::getUrl(array_filter([
                        'lead' => $record->id, 'block' => $record->unit?->block_id, 'unit' => $record->unit_id,
                    ])));
                }),
            ActionGroup::make([
                EditAction::make(),
                Action::make('lose')->label('Отказ')->icon(Heroicon::OutlinedXMark)->color('danger')->authorize('update')->requiresConfirmation()
                    ->visible(fn (Lead $record): bool => in_array($record->status, [LeadStatus::New, LeadStatus::InProgress], true))
                    ->action(fn (Lead $record) => $record->update(['status' => LeadStatus::Lost, 'manager_id' => $record->manager_id ?? auth()->id()])),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeads::route('/')];
    }
}

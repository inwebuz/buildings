<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Pages\ManageTasks;
use App\Filament\SalesResource;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class TaskResource extends SalesResource
{
    protected static ?string $model = Task::class;

    protected static ?string $modelLabel = 'задача';

    protected static ?string $pluralModelLabel = 'Задачи';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 5;

    public static function getNavigationBadge(): ?string
    {
        $count = Task::query()->where('user_id', auth()->id())->whereNull('done_at')->where('due_at', '<=', now()->endOfDay())->count();

        return $count ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Что сделать')->required()->maxLength(255)->columnSpanFull(),
            DateTimePicker::make('due_at')->label('Срок')->seconds(false)->required()->default(fn () => now()->addDay()->setTime(10, 0)),
            ClientResource::select()->required(false),
            self::managerField('user_id', 'Исполнитель'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('due_at')->label('Срок')->dateTime('d.m.Y H:i')->sortable()
                ->color(fn (Task $record): ?string => $record->done_at === null && $record->due_at->isPast() ? 'danger' : null),
            TextColumn::make('title')->label('Задача')->searchable()->wrap(),
            TextColumn::make('client.name')->label('Клиент'),
            TextColumn::make('manager.name')->label('Исполнитель'),
            TextColumn::make('done_at')->label('Выполнена')->dateTime('d.m.Y H:i')->placeholder('Нет'),
        ])->defaultSort('due_at')->filters([
            TernaryFilter::make('done_at')->label('Состояние')->nullable()->trueLabel('Выполненные')->falseLabel('Открытые')->default(false),
        ])->recordActions([
            Action::make('done')->label('Готово')->icon(Heroicon::OutlinedCheck)->authorize('update')
                ->visible(fn (Task $record): bool => $record->done_at === null)
                ->action(fn (Task $record) => $record->update(['done_at' => now()])),
            EditAction::make(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTasks::route('/')];
    }
}

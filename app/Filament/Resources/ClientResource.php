<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Pages\ManageClients;
use App\Filament\SalesResource;
use App\Models\Client;
use App\Support\Phone;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ClientResource extends SalesResource
{
    protected static ?string $model = Client::class;

    protected static ?string $modelLabel = 'клиент';

    protected static ?string $pluralModelLabel = 'Клиенты';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            ...self::contactFields(),
            TextInput::make('passport')->label('Серия и номер паспорта')->maxLength(50)->autocomplete(false),
            TextInput::make('pinfl')->label('ПИНФЛ')->regex('/^\d{14}$/')->autocomplete(false),
            TextInput::make('address')->label('Адрес прописки')->maxLength(500)->columnSpanFull(),
            Textarea::make('note')->label('Заметка')->maxLength(5000)->columnSpanFull(),
            self::managerField('manager_id', 'Менеджер'),
        ]);
    }

    public static function contactFields(): array
    {
        return [
            TextInput::make('name')->label('ФИО')->required()->maxLength(255),
            self::phoneField()->rule(fn (?Client $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                $taken = Client::query()->where('phone', Phone::normalize($value))->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))->first();
                if ($taken) {
                    $fail($taken->isVisibleTo(auth()->user()) ? "Этот телефон уже у клиента «{$taken->name}»."
                        : 'Клиент с этим телефоном закреплён за другим менеджером. Обратитесь к руководителю продаж.');
                }
            }),
            TextInput::make('email')->label('Email')->email()->maxLength(255),
        ];
    }

    public static function phoneField(): TextInput
    {
        return TextInput::make('phone')->label('Телефон')->tel()->required()->maxLength(30)->placeholder('+998 90 123 45 67')
            ->telRegex('/^[+\d\s()\-.]+$/')
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (Phone::normalize($value) === null) {
                    $fail('Проверьте номер телефона.');
                }
            });
    }

    public static function select(): Select
    {
        $label = fn (Client $client): string => $client->name.' · '.$client->phone;

        return Select::make('client_id')->label('Клиент')->required()->searchable()
            ->getSearchResultsUsing(fn (string $search): array => Client::query()->visibleTo(auth()->user())
                ->where(fn ($query) => $query->whereLike('name', "%$search%")
                    ->when(preg_replace('/\D+/', '', $search), fn ($query, string $digits) => $query->orWhereLike('phone', "%$digits%")))
                ->limit(30)->get()->mapWithKeys(fn (Client $client): array => [$client->id => $label($client)])->all())
            ->getOptionLabelUsing(function (mixed $value) use ($label): ?string {
                $client = Client::query()->visibleTo(auth()->user())->find($value);

                return $client ? $label($client) : null;
            });
    }

    /** @return array<string, mixed> */
    public static function withManager(array $data): array
    {
        return ['manager_id' => self::isHead() ? ($data['manager_id'] ?? auth()->id()) : auth()->id()] + $data;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('ФИО')->searchable(),
            TextColumn::make('phone')->label('Телефон')->searchable(),
            TextColumn::make('deals_count')->label('Сделок')->counts('deals'),
            TextColumn::make('manager.name')->label('Менеджер'),
            TextColumn::make('created_at')->label('Добавлен')->date('d.m.Y')->sortable(),
        ])->defaultSort('id', 'desc')->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->mutateDataUsing(self::withManager(...));
    }

    public static function getPages(): array
    {
        return ['index' => ManageClients::route('/')];
    }
}

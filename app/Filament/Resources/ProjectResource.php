<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Pages\ManageProjects;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $modelLabel = 'проект';

    protected static ?string $pluralModelLabel = 'Проекты';

    protected static string|\UnitEnum|null $navigationGroup = 'Каталог';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        $tabs = array_map(fn (string $locale): Tab => Tab::make(strtoupper($locale))->schema([
            TextInput::make("name.$locale")->label('Название')->required($locale === 'ru')->maxLength(255),
            TextInput::make("address.$locale")->label('Адрес')->maxLength(255),
            Textarea::make("description.$locale")->label('Описание')->rows(5),
        ]), ['ru', 'uz', 'en']);

        return $schema->components([
            Tabs::make('Переводы')->tabs($tabs)->columnSpanFull(),
            TextInput::make('slug')->label('Адрес страницы')->required()->maxLength(255)->rule('alpha_dash:ascii')->unique(ignoreRecord: true),
            DatePicker::make('completion_date')->label('Срок сдачи'),
            TextInput::make('latitude')->label('Широта')->numeric()->minValue(-90)->maxValue(90),
            TextInput::make('longitude')->label('Долгота')->numeric()->minValue(-180)->maxValue(180),
            FileUpload::make('cover')->label('Обложка')->image()->disk('public')->directory('projects')->visibility('public')->maxSize(12288),
            TextInput::make('sort')->label('Порядок')->integer()->minValue(0)->default(0)->required(),
            Toggle::make('is_published')->label('Опубликован'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Название'),
            TextColumn::make('blocks_count')->label('Блоков')->counts('blocks'),
            TextColumn::make('units_count')->label('Помещений')->counts('units'),
            IconColumn::make('is_published')->label('Опубликован')->boolean(),
        ])->defaultSort('sort')->recordActions([
            Action::make('open')->label('На сайте')->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->url(fn (Project $record): string => url('projects/'.$record->slug), shouldOpenInNewTab: true)
                ->visible(fn (Project $record): bool => $record->is_published),
            EditAction::make()->mutateRecordDataUsing(function (array $data, Project $record): array {
                foreach ($record->getTranslatableAttributes() as $field) {
                    $data[$field] = $record->getTranslations($field);
                }

                return $data;
            })->using(function (Project $record, array $data): Project {
                foreach ($record->getTranslatableAttributes() as $field) {
                    $record->replaceTranslations($field, array_filter($data[$field] ?? [], filled(...)));
                    unset($data[$field]);
                }
                $record->update($data);

                return $record;
            }),
            DeleteAction::make(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageProjects::route('/')];
    }
}

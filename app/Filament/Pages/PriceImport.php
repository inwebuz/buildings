<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ReportsErrors;
use App\Filament\Resources\BlockResource;
use App\Filament\Resources\DealResource;
use App\Models\Project;
use App\Services\Sales\PriceService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class PriceImport extends Page
{
    use ReportsErrors;

    protected static ?string $title = 'Цены из Excel';

    protected static string|\UnitEnum|null $navigationGroup = 'Продажи';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.price-import';

    #[Locked]
    public ?int $projectId = null;

    /** @var array{changes: array, errors: array, unchanged: int}|null */
    #[Locked]
    public ?array $preview = null;

    public static function canAccess(): bool
    {
        return DealResource::isHead();
    }

    protected function getHeaderActions(): array
    {
        $project = fn (): Select => Select::make('project_id')->label('Проект')->options(BlockResource::projects())
            ->default(array_key_first(BlockResource::projects()))->required();

        return [
            Action::make('download')->label('Скачать цены')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->schema([$project()])
                ->action(function (array $data) {
                    $model = Project::query()->findOrFail($data['project_id']);
                    $path = tempnam(sys_get_temp_dir(), 'prices');
                    app(PriceService::class)->export($model, $path);

                    return response()->download($path, 'prices-'.$model->slug.'-'.today()->toDateString().'.xlsx')->deleteFileAfterSend();
                }),
            Action::make('upload')->label('Загрузить файл')->icon(Heroicon::OutlinedArrowUpTray)
                ->schema([
                    $project(),
                    FileUpload::make('file')->label('Файл xlsx')->required()->storeFiles(false)->maxSize(5120)
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
                ])
                ->action(function (array $data, Action $action): void {
                    /** @var TemporaryUploadedFile $file */
                    $file = $data['file'];
                    self::attempt($action, function () use ($data, $file): void {
                        $this->preview = app(PriceService::class)->preview(Project::query()->findOrFail($data['project_id']), $file->getRealPath());
                        $this->projectId = (int) $data['project_id'];
                    }, 'Файл проверен');
                    $file->delete();
                }),
        ];
    }

    public function applyAction(): Action
    {
        return Action::make('apply')->label('Применить изменения')
            ->visible(fn (): bool => ($this->preview['changes'] ?? []) !== [])
            ->requiresConfirmation()
            ->modalDescription(fn (): string => 'Будет изменено цен: '.count($this->preview['changes'] ?? []).'. Строки с ошибками пропускаются.')
            ->action(function (Action $action): void {
                self::attempt($action, fn () => app(PriceService::class)->apply(
                    Project::query()->findOrFail($this->projectId), $this->preview['changes'],
                ), 'Цены обновлены');
                $this->preview = null;
            });
    }
}

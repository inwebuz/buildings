<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Concerns\ReportsErrors;
use App\Filament\Resources\ContractResource;
use App\Services\Sales\ContractDocumentService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListContracts extends ListRecords
{
    use ReportsErrors;

    protected static string $resource = ContractResource::class;

    public function getSubheading(): ?string
    {
        return app(ContractDocumentService::class)->isCustom() ? null : 'Сейчас договоры составляются по образцу. Загрузите шаблон вашей компании.';
    }

    protected function getHeaderActions(): array
    {
        return [ActionGroup::make([
            Action::make('downloadTemplate')->label('Скачать шаблон')->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn () => response()->download(app(ContractDocumentService::class)->path(), 'contract-template.docx')),
            Action::make('fields')->label('Поля шаблона')->icon(Heroicon::OutlinedInformationCircle)
                ->modalContent(fn () => view('filament.contract-fields'))->modalSubmitAction(false)->modalCancelActionLabel('Закрыть'),
            Action::make('uploadTemplate')->label('Загрузить шаблон')->icon(Heroicon::OutlinedArrowUpTray)
                ->modalDescription('Новый шаблон действует для новых договоров. Уже составленные не изменятся.')
                ->schema([
                    FileUpload::make('file')->label('Файл Word (.docx)')->required()->storeFiles(false)->maxSize(5120)
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.wordprocessingml.document']),
                ])
                ->action(function (array $data, Action $action): void {
                    /** @var TemporaryUploadedFile $file */
                    $file = $data['file'];
                    self::attempt($action, fn () => app(ContractDocumentService::class)->replaceTemplate($file->getRealPath()), 'Шаблон обновлён');
                    $file->delete();
                }),
        ])->label('Шаблон договора')->icon(Heroicon::OutlinedDocumentText)->button()->color('gray')
            ->visible(fn (): bool => ContractResource::isHead())];
    }
}

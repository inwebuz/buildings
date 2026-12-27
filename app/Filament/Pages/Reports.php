<?php

namespace App\Filament\Pages;

use App\Enums\StaffRole;
use App\Services\Sales\FinanceReport;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Throwable;

class Reports extends Page
{
    protected static ?string $title = 'Отчёты';

    protected static string|\UnitEnum|null $navigationGroup = 'Деньги';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.reports';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Accountant) ?? false;
    }

    public function mount(): void
    {
        [$from, $to] = $this->period();
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    protected function getViewData(): array
    {
        $report = new FinanceReport(...$this->period());

        return ['sales' => $report->sales(), 'receipts' => $report->receipts(), 'debts' => $report->debts(), 'expected' => $report->expected(), 'managers' => $report->managers()];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('export')->label('Скачать Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->action(function () {
            $path = tempnam(sys_get_temp_dir(), 'report');
            [$from, $to] = $this->period();
            (new FinanceReport($from, $to))->export($path);

            return response()->download($path, 'report-'.$from->toDateString().'-'.$to->toDateString().'.xlsx')->deleteFileAfterSend();
        })];
    }

    /** Dates come from the address bar, so anything unreadable falls back to the current month. @return array{CarbonImmutable, CarbonImmutable} */
    private function period(): array
    {
        $read = function (string $value, CarbonImmutable $default): CarbonImmutable {
            try {
                return preg_match('/^20\d\d-\d\d-\d\d$/', $value) ? CarbonImmutable::parse($value) : $default;
            } catch (Throwable) {
                return $default;
            }
        };
        $from = $read($this->from, CarbonImmutable::today()->startOfMonth());
        $to = $read($this->to, CarbonImmutable::today());

        return $from->isAfter($to) ? [$to, $from] : [$from, $to];
    }
}

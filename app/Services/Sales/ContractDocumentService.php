<?php

namespace App\Services\Sales;

use App\Enums\Currency;
use App\Models\Contract;
use App\Models\ScheduleItem;
use App\Models\Unit;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use NumberFormatter;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use Throwable;

/** Fills the Word template. The company can upload its own; until then a sample is used. */
class ContractDocumentService
{
    private const CUSTOM = 'templates/contract.docx';

    /** Placeholder => what it means. Shown to the person who prepares the template. */
    public const FIELDS = [
        'contract_number' => 'номер договора', 'contract_date' => 'дата договора',
        'buyer_name' => 'ФИО покупателя', 'buyer_passport' => 'паспорт', 'buyer_pinfl' => 'ПИНФЛ',
        'buyer_address' => 'адрес прописки', 'buyer_phone' => 'телефон',
        'project_name' => 'проект', 'project_address' => 'адрес проекта', 'completion_date' => 'срок сдачи',
        'total' => 'сумма договора', 'total_words' => 'сумма прописью', 'down_payment' => 'первый взнос', 'months' => 'месяцев рассрочки',
        'rate' => 'курс доллара, если цена пересчитана',
    ];

    /** Repeated table rows: the row is found by its first placeholder. */
    public const ROWS = [
        'помещения' => ['unit_number' => 'номер', 'unit_block' => 'блок', 'unit_type' => 'тип', 'unit_floor' => 'этаж', 'unit_rooms' => 'комнат', 'unit_area' => 'площадь, м²', 'unit_price' => 'цена'],
        'график' => ['pay_no' => 'номер платежа', 'pay_date' => 'дата', 'pay_amount' => 'сумма'],
    ];

    private const REQUIRED = ['contract_number', 'buyer_name', 'total', 'unit_number', 'pay_no'];

    public function render(Contract $contract): string
    {
        $units = $contract->deal->units()->with(['block.project', 'floor'])->orderBy('units.id')->get();
        $project = $units->first()->block->project;
        $buyer = $contract->buyer;
        $template = $this->open($this->path());
        $known = $template->getVariables();

        foreach ([['unit_number', $this->unitRows($contract, $units)], ['pay_no', $this->paymentRows($contract)]] as [$key, $rows]) {
            if (in_array($key, $known, true)) {
                $template->cloneRowAndSetValues($key, array_map(fn (array $row): array => array_map($this->clean(...), $row), $rows));
            }
        }
        $template->setValues(array_map($this->clean(...), [
            'contract_number' => $contract->number, 'contract_date' => $contract->date->format('d.m.Y'),
            'buyer_name' => $buyer['name'], 'buyer_passport' => $buyer['passport'], 'buyer_pinfl' => $buyer['pinfl'] ?? '—',
            'buyer_address' => $buyer['address'], 'buyer_phone' => $buyer['phone'],
            'project_name' => $project->getTranslation('name', 'ru'), 'project_address' => $project->getTranslation('address', 'ru') ?: '—',
            'completion_date' => $project->completion_date?->format('d.m.Y') ?? '—',
            'total' => $contract->money($contract->total), 'total_words' => self::words($contract->total, $contract->currency),
            'down_payment' => $contract->money($contract->down_payment), 'months' => $contract->months,
            'rate' => $contract->rate ? Currency::UZS->format($contract->rate) : '—',
        ]));

        return $this->bytes($template);
    }

    public function path(): string
    {
        return $this->isCustom() ? Storage::disk('local')->path(self::CUSTOM) : resource_path('contracts/sample.docx');
    }

    public function isCustom(): bool
    {
        return Storage::disk('local')->exists(self::CUSTOM);
    }

    /** Refuses a template with a misspelt or missing field, because the gap would show only in a signed contract. */
    public function replaceTemplate(string $path): void
    {
        $found = $this->open($path)->getVariables();
        $known = array_merge(array_keys(self::FIELDS), ...array_map(array_keys(...), array_values(self::ROWS)));
        if ($unknown = array_diff($found, $known)) {
            $this->fail('В шаблоне есть неизвестные поля: '.implode(', ', array_slice($unknown, 0, 10)).'.');
        }
        if ($missing = array_diff(self::REQUIRED, $found)) {
            $this->fail('В шаблоне нет обязательных полей: '.implode(', ', $missing).'.');
        }
        try {
            foreach (['unit_number', 'pay_no'] as $row) {
                $this->open($path)->cloneRow($row, 2);
            }
        } catch (Throwable) {
            $this->fail('Поля unit_number и pay_no должны стоять в строках таблиц.');
        }
        Storage::disk('local')->put(self::CUSTOM, file_get_contents($path));
    }

    /** 1 234,50 becomes "одна тысяча двести тридцать четыре сум 50 тийин". */
    public static function words(int $minor, Currency $currency): string
    {
        $words = (new NumberFormatter('ru', NumberFormatter::SPELLOUT))->format(intdiv($minor, Currency::MINOR_UNITS));
        [$main, $small] = $currency === Currency::USD ? ['долл. США', 'центов'] : ['сум', 'тийин'];

        return $words.' '.$main.' '.sprintf('%02d', $minor % Currency::MINOR_UNITS).' '.$small;
    }

    private function unitRows(Contract $contract, iterable $units): array
    {
        $listTotal = $contract->deal->total();
        $left = $contract->total;
        $rows = [];
        foreach ($units as $index => $unit) {
            /** @var Unit $unit */
            // Shares of the contract total; the last unit takes the rounding, so the column always adds up.
            $price = $index === count($units) - 1 ? $left : (int) round($contract->total * ($unit->pivot->price / $listTotal));
            $left -= $price;
            $rows[] = [
                'unit_number' => $unit->number, 'unit_block' => $unit->block->name, 'unit_type' => $unit->type->getLabel(),
                'unit_floor' => $unit->floor->number, 'unit_rooms' => $unit->rooms ?? '—',
                'unit_area' => number_format($unit->area, 2, ',', ''), 'unit_price' => $contract->money($price),
            ];
        }

        return $rows;
    }

    private function paymentRows(Contract $contract): array
    {
        return $contract->schedule()->get()->map(fn (ScheduleItem $item): array => [
            'pay_no' => $item->number, 'pay_date' => $item->due_on->format('d.m.Y'), 'pay_amount' => $contract->money($item->amount),
        ])->all();
    }

    private function open(string $path): TemplateProcessor
    {
        Settings::setOutputEscapingEnabled(true);
        try {
            return new TemplateProcessor($path);
        } catch (Throwable) {
            $this->fail('Файл не похож на документ Word (.docx).');
        }
    }

    private function bytes(TemplateProcessor $template): string
    {
        $path = $template->save();
        try {
            return file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /** Typed text must not be able to add a placeholder of its own. */
    private function clean(string|int $value): string
    {
        return str_replace(['${', '}'], ['$ (', ')'], (string) $value);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['template' => $message]);
    }
}

<?php

namespace App\Services\Sales;

use App\Enums\Currency;
use App\Enums\UnitStatus;
use App\Models\Project;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;

/** Mass price changes touch only units that nobody has booked or bought. */
class PriceService
{
    private const HEADER = ['Блок', 'Тип', 'Номер', 'Этаж', 'Площадь, м²', 'Цена', 'Валюта', 'Статус'];

    private const EDITABLE = [UnitStatus::Free, UnitStatus::Unavailable];

    private const MAX_ROWS = 20000;

    /**
     * @param  list<int>  $unitIds
     * @param  int  $basisPoints  hundredths of a percent, 250 = +2.5 %
     * @param  int  $roundTo  round to this many whole currency units
     */
    public function changeByPercent(array $unitIds, int $basisPoints, int $roundTo): int
    {
        if ($basisPoints <= -10000 || $basisPoints > 10000 || $roundTo < 1) {
            $this->fail('Неверный процент или округление.');
        }

        return DB::transaction(function () use ($unitIds, $basisPoints, $roundTo): int {
            $units = Unit::query()->whereKey($unitIds)->whereIn('status', self::EDITABLE)->whereNotNull('price')->orderBy('id')->lockForUpdate()->get();
            $step = $roundTo * Currency::MINOR_UNITS;
            foreach ($units as $unit) {
                // One division at the end keeps everything in integers.
                $price = intdiv($unit->price * (10000 + $basisPoints) + 5000 * $step, 10000 * $step) * $step;
                if ($price <= 0) {
                    $this->fail($unit->title().': после округления цена станет нулевой.');
                }
                $unit->update(['price' => $price]);
            }

            return $units->count();
        });
    }

    public function export(Project $project, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(self::HEADER));
        foreach ($project->units()->with(['block', 'floor'])->orderBy('units.id')->get() as $unit) {
            $writer->addRow(Row::fromValues([
                $unit->block->name, $unit->type->getLabel(), $unit->number, $unit->floor->number, $unit->area,
                $unit->price === null ? null : $unit->price / Currency::MINOR_UNITS, $unit->currency->value, $unit->status->getLabel(),
            ]));
        }
        $writer->close();
    }

    /**
     * Reads the file without changing anything.
     *
     * @return array{changes: list<array{id: int, title: string, old: ?string, old_price: ?int, old_currency: string, price: int, currency: string, new: string}>, errors: list<string>, unchanged: int}
     */
    public function preview(Project $project, string $path): array
    {
        $units = [];
        foreach ($project->units()->with('block')->get() as $unit) {
            $units[$this->key($unit->block->name, $unit->type->getLabel(), $unit->number)] = $unit;
        }

        $result = ['changes' => [], 'errors' => [], 'unchanged' => 0];
        $seen = [];
        foreach ($this->rows($path) as $line => [$block, $type, $number, , , $price, $currency]) {
            $unit = $units[$this->key($block, $type, $number)] ?? null;
            $minor = $this->parsePrice($price);
            $currency = Currency::tryFrom(mb_strtoupper(trim((string) $currency)));
            $error = match (true) {
                $unit === null => "помещение не найдено ($block, $type, $number)",
                isset($seen[$unit->id]) => 'помещение уже было в файле',
                $minor === null => 'неверная цена',
                $currency === null => 'валюта должна быть UZS или USD',
                default => null,
            };
            if ($unit) {
                $seen[$unit->id] = true;
            }
            // Untouched rows are always fine, including units without a price or already sold.
            if ($unit && $error === 'неверная цена' && blank($price) && $unit->price === null) {
                $result['unchanged']++;

                continue;
            }
            if ($error === null && $unit->price === $minor && $unit->currency === $currency) {
                $result['unchanged']++;

                continue;
            }
            if ($error === null && ! in_array($unit->status, self::EDITABLE, true)) {
                $error = $unit->title().': '.mb_strtolower($unit->status->getLabel()).', цену менять нельзя';
            }
            if ($error !== null) {
                $result['errors'][] = "Строка $line: $error";

                continue;
            }
            $result['changes'][] = [
                'id' => $unit->id, 'title' => $unit->block->name.' · '.$unit->title(),
                'old' => $unit->formattedPrice(), 'old_price' => $unit->price, 'old_currency' => $unit->currency->value,
                'price' => $minor, 'currency' => $currency->value, 'new' => $currency->format($minor),
            ];
        }

        return $result;
    }

    /** Applies a preview; stops if anything has changed since it was built. */
    public function apply(Project $project, array $changes): int
    {
        return DB::transaction(function () use ($project, $changes): int {
            $units = Unit::query()->whereKey(array_column($changes, 'id'))->whereIn('block_id', $project->blocks()->select('id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($changes as $change) {
                $unit = $units[$change['id']] ?? null;
                if (! $unit || ! in_array($unit->status, self::EDITABLE, true) || $unit->price !== $change['old_price']
                    || $unit->currency->value !== $change['old_currency']) {
                    $this->fail('Данные изменились после проверки файла. Загрузите его ещё раз.');
                }
                $unit->update(['price' => $change['price'], 'currency' => $change['currency']]);
            }

            return count($changes);
        });
    }

    /** @return iterable<int, array> */
    private function rows(string $path): iterable
    {
        $reader = new Reader;
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = array_pad($row->toArray(), count(self::HEADER), null);
                    if ($line === 1) {
                        if (array_slice($values, 0, 7) !== array_slice(self::HEADER, 0, 7)) {
                            $this->fail('Заголовки не совпадают. Скачайте файл с ценами и измените в нём только цену и валюту.');
                        }

                        continue;
                    }
                    if ($line > self::MAX_ROWS) {
                        $this->fail('В файле слишком много строк.');
                    }
                    if (array_filter($values, filled(...)) !== []) {
                        yield $line => $values;
                    }
                }
                break;
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->fail('Не удалось прочитать файл. Нужен формат xlsx.');
        } finally {
            $reader->close();
        }
    }

    private function parsePrice(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], $value);
        }
        if (! is_numeric($value) || $value <= 0 || $value > 1_000_000_000_000) {
            return null;
        }

        return (int) round((float) $value * Currency::MINOR_UNITS);
    }

    private function key(mixed ...$parts): string
    {
        return implode('|', array_map(fn (mixed $part): string => mb_strtolower(trim((string) $part)), $parts));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['price' => $message]);
    }
}

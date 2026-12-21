<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Receive many units from a CSV or Excel file: read, check every row
 * (preview), then import the rows without errors.
 *
 * Columns (first row = headers, any order): model, serial, and optional
 * inventory_number, purchase_date, purchase_price, warranty_until,
 * supplier, invoice_number. The model is matched by name or part number.
 */
class StockImport
{
    public const COLUMNS = ['model', 'serial', 'inventory_number', 'purchase_date', 'purchase_price', 'warranty_until', 'supplier', 'invoice_number'];

    public const MAX_ROWS = 2000;

    public function __construct(private StockService $stock) {}

    /**
     * Read and check a file.
     *
     * @return array<int, array{line: int, data: array, product_id: ?string, errors: string[]}>
     */
    public function preview(string $path, string $extension): array
    {
        $rows = $this->read($path, strtolower($extension));
        $models = Product::all();
        $seenSerials = [];
        $seenInventory = [];
        $result = [];

        foreach ($rows as $line => $data) {
            $errors = [];
            $data['serial'] = StockService::normalize($data['serial'] ?? '');
            $data['inventory_number'] = trim((string) ($data['inventory_number'] ?? '')) ?: null;
            $name = mb_strtolower(trim((string) ($data['model'] ?? '')));

            $product = $models->first(fn (Product $p) => mb_strtolower($p->name) === $name || ($p->part_number && mb_strtolower($p->part_number) === $name));

            if (! $product) {
                $errors[] = __('Model not found in the catalog: :name', ['name' => $data['model'] ?? '']);
            }

            if ($data['serial'] === '') {
                $errors[] = __('Serial number is empty.');
            } elseif ($product) {
                $key = $product->id.'|'.$data['serial'];
                if (isset($seenSerials[$key])) {
                    $errors[] = __('Repeated in the file (line :line).', ['line' => $seenSerials[$key]]);
                } elseif (Asset::where('product_id', $product->id)->where('serial', $data['serial'])->exists()) {
                    $errors[] = __('Already registered.');
                }
                $seenSerials[$key] ??= $line;
            }

            if ($data['inventory_number']) {
                if (isset($seenInventory[$data['inventory_number']]) || Asset::where('inventory_number', $data['inventory_number'])->exists()) {
                    $errors[] = __('This inventory number is already used.');
                }
                $seenInventory[$data['inventory_number']] = true;
            }

            foreach (['purchase_date', 'warranty_until'] as $field) {
                $data[$field] = $this->date($data[$field] ?? null, $errors, $field);
            }

            $price = $data['purchase_price'] ?? null;
            $price = is_string($price) ? str_replace([' ', "\u{00A0}", ','], ['', '', '.'], $price) : $price;
            if (filled($price) && (! is_numeric($price) || $price < 0)) {
                $errors[] = __('Price must be a number.');
            }
            $data['purchase_price'] = filled($price) && is_numeric($price) ? (float) $price : null;

            foreach (['supplier', 'invoice_number'] as $field) {
                $data[$field] = filled($data[$field] ?? null) ? mb_substr(trim((string) $data[$field]), 0, 255) : null;
            }

            $result[] = ['line' => $line, 'data' => $data, 'product_id' => $product?->id, 'model' => $product?->name, 'errors' => $errors];
        }

        return $result;
    }

    /** Import the rows without errors into a warehouse. Returns how many units were added. */
    public function commit(array $rows, Warehouse $warehouse, User $by): int
    {
        $valid = array_filter($rows, fn ($row) => ! $row['errors']);

        return DB::transaction(function () use ($valid, $warehouse, $by) {
            foreach ($valid as $row) {
                $this->stock->receive($warehouse, Product::findOrFail($row['product_id']), [['serial' => $row['data']['serial'], 'inventory' => $row['data']['inventory_number']]], $row['data'], $by);
            }

            return count($valid);
        });
    }

    /** @return array<int, array<string, mixed>> line number => column => value */
    public function read(string $path, string $extension, array $columns = self::COLUMNS): array
    {
        if ($extension === 'xlsx') {
            $reader = new XlsxReader;
        } else {
            $reader = new CsvReader(new CsvOptions(FIELD_DELIMITER: $this->delimiter($path)));
        }

        $reader->open($path);
        $headers = null;
        $rows = [];
        $line = 0;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $line++;
                $cells = $row->toArray();

                if ($headers === null) {
                    $headers = array_map(fn ($h) => str_replace([' ', '-'], '_', mb_strtolower(trim((string) $h))), $cells);
                    $headers[0] = ltrim($headers[0] ?? '', "\u{FEFF}");

                    continue;
                }

                if (! array_filter($cells, fn ($c) => filled($c))) {
                    continue;
                }

                $rows[$line] = array_intersect_key(array_combine(
                    array_slice($headers, 0, count($cells)),
                    array_slice($cells, 0, count($headers)),
                ) ?: [], array_flip($columns));

                if (count($rows) > self::MAX_ROWS) {
                    break 2;
                }
            }

            break; // first sheet only
        }

        $reader->close();

        return $rows;
    }

    /** Excel in Uzbekistan and Russia often saves CSV with ";". */
    private function delimiter(string $path): string
    {
        $first = (string) fgets(fopen($path, 'r'));

        return substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    }

    private function date(mixed $value, array &$errors, string $field): ?string
    {
        if (blank($value)) {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        // A date cell without a date format: Excel's day number (days since 30.12.1899).
        if (is_numeric($value) && $value > 20000 && $value < 80000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->format('Y-m-d');
        }

        foreach (['Y-m-d', 'd.m.Y', 'd/m/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, trim((string) $value));
                if ($date && $date->format($format) === trim((string) $value)) {
                    return $date->format('Y-m-d');
                }
            } catch (Throwable) {
            }
        }

        $errors[] = __('Wrong date (use 31.12.2026): :value', ['value' => $value]);

        return null;
    }
}

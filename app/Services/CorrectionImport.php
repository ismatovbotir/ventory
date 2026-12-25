<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Opening balance from an Excel or CSV file (decided 2026-12-25): read, match, preview, then load into a draft.
 *
 * A row is one device (with a serial or an inventory number) or several of a model (quantity above 1, no
 * serials: they are scanned later in the draft). Names in the file that are not found (a model, a place, a
 * person) are matched by hand once per name, not per row. Nothing is saved until the draft is made, and
 * nothing is in stock until that draft is posted.
 */
class CorrectionImport
{
    public const COLUMNS = ['model', 'quantity', 'serial', 'inventory_number', 'place', 'responsible', 'price', 'faulty'];

    /** Headers people really use (lower case, spaces as "_") => our column. */
    public const ALIASES = [
        'модель' => 'model', 'наименование' => 'model', 'название' => 'model', 'nomi' => 'model', 'name' => 'model',
        'количество' => 'quantity', 'кол_во' => 'quantity', 'кол.' => 'quantity', 'soni' => 'quantity', 'miqdori' => 'quantity', 'qty' => 'quantity',
        'серийный_номер' => 'serial', 'серийный' => 'serial', 'seriya_raqami' => 'serial', 'serial_number' => 'serial', 'sn' => 'serial', 's/n' => 'serial',
        'инвентарный_номер' => 'inventory_number', 'инвентарный' => 'inventory_number', 'inventar_raqami' => 'inventory_number', 'inventory' => 'inventory_number',
        'место' => 'place', 'склад' => 'place', 'филиал' => 'place', 'joy' => 'place', 'joylashuv' => 'place', 'location' => 'place',
        'ответственный' => 'responsible', 'масъул' => 'responsible', 'masul' => 'responsible', 'masʼul' => 'responsible', 'employee' => 'responsible',
        'цена' => 'price', 'стоимость' => 'price', 'narx' => 'price', 'narxi' => 'price',
        'неисправен' => 'faulty', 'неисправно' => 'faulty', 'nosoz' => 'faulty',
    ];

    /** Devices one row may stand for, and one file may bring (a correction holds 2000 lines). */
    public const MAX_QUANTITY = 500;

    public const MAX_DEVICES = 2000;

    /** Answers in a match that mean "leave these rows out" / "nobody". */
    public const SKIP = 'skip';

    public const NOBODY = 'none';

    public function __construct(private StockImport $files) {}

    /** @return array<int, array<string, string>> file line => our column => trimmed text */
    public function read(string $path, string $extension): array
    {
        $rows = $this->files->read($path, $extension, [...self::COLUMNS, ...array_keys(self::ALIASES)]);

        return array_map(function (array $row) {
            $out = array_fill_keys(self::COLUMNS, '');
            foreach ($row as $header => $value) {
                $column = self::ALIASES[$header] ?? $header;
                if ($out[$column] === '') {
                    $out[$column] = trim((string) (is_float($value) && floor($value) == $value ? (int) $value : $value));
                }
            }

            return $out;
        }, $rows);
    }

    public static function key(string $text): string
    {
        return mb_strtolower(trim($text));
    }

    /**
     * Check every row against the catalog, the places and the people the user may use, and the answers given so far.
     *
     * @param  array  $map  ['model' => [name => product id|skip], 'place' => [name => "w:<id>"|"b:<id>"|skip], 'responsible' => [name => employee id|none]]
     * @return array{rows: array<int, array>, ask: array<string, array<string, int>>, devices: int, ready: int, bad: int, skipped: int}
     */
    public function check(array $rows, array $map, User $user): array
    {
        $products = Product::orderBy('name')->get(['id', 'name', 'part_number']);
        $places = $this->places($user);
        $employees = Employee::active()->orderBy('name')->get(['id', 'name']);
        $byName = fn (Collection $list, string $key, string ...$fields) => $list->first(fn ($m) => collect($fields)->contains(fn ($f) => filled($m->{$f}) && self::key((string) $m->{$f}) === $key));

        $ask = ['model' => [], 'place' => [], 'responsible' => []];
        $out = [];
        foreach ($rows as $line => $r) {
            $errors = [];
            $row = ['line' => $line, 'model' => $r['model'], 'place_text' => $r['place'], 'responsible_text' => $r['responsible'], 'skip' => false,
                'serial' => StockService::normalize($r['serial']), 'inventory' => $r['inventory_number'], 'faulty' => in_array(self::key($r['faulty']), ['1', 'yes', 'ha', 'да', 'faulty', '+', 'x'], true)];

            // Model: the answer given for this name, else the catalog by name or part number.
            $key = self::key($r['model']);
            $answer = $map['model'][$key] ?? null;
            $product = $answer && $answer !== self::SKIP ? $products->firstWhere('id', $answer) : ($key === '' ? null : $byName($products, $key, 'name', 'part_number'));
            if ($key === '') {
                $errors[] = __('The model is empty.');
            } elseif ($answer === self::SKIP) {
                $row['skip'] = true;
            } elseif (! $product) {
                $ask['model'][$r['model']] = ($ask['model'][$r['model']] ?? 0) + 1;
                $errors[] = __('Model not found in the catalog: :name', ['name' => $r['model']]);
            }
            $row += ['product_id' => $product?->id, 'product' => $product?->name];

            // Place: a warehouse or a branch; an empty cell is asked once for all such rows.
            $key = self::key($r['place']);
            $answer = $map['place'][$key] ?? null;
            $place = $answer && $answer !== self::SKIP && isset($places[$answer]) ? $answer : ($key === '' ? null : (array_search($key, array_map(self::key(...), $places), true) ?: null));
            if ($answer === self::SKIP) {
                $row['skip'] = true;
            } elseif (! $place) {
                $ask['place'][$r['place']] = ($ask['place'][$r['place']] ?? 0) + 1;
                $errors[] = $key === '' ? __('The place is empty.') : __('Place not found: :name', ['name' => $r['place']]);
            }
            $row += ['place' => $place, 'place_name' => $place ? $places[$place] : null];

            // Responsible person: optional; an unknown name is asked.
            $key = self::key($r['responsible']);
            $answer = $map['responsible'][$key] ?? null;
            $person = $key === '' || $answer === self::NOBODY ? null : ($answer ? $employees->firstWhere('id', $answer) : $byName($employees, $key, 'name'));
            if ($key !== '' && $answer !== self::NOBODY && ! $person) {
                $ask['responsible'][$r['responsible']] = ($ask['responsible'][$r['responsible']] ?? 0) + 1;
                $errors[] = __('Employee not found: :name', ['name' => $r['responsible']]);
            }
            if ($person && $place && str_starts_with($place, 'w:')) {
                $errors[] = __('A responsible person is only for devices at a branch.');
            }
            if ($person && $row['faulty']) {
                $errors[] = __('A faulty device has no responsible person.');
            }
            $row += ['employee_id' => $person?->id, 'employee' => $person?->name];

            // Quantity: empty = 1; several only without a serial or an inventory number of their own.
            $quantity = $r['quantity'] === '' ? 1 : (ctype_digit($r['quantity']) ? (int) $r['quantity'] : 0);
            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                $errors[] = __('The quantity must be a whole number from 1 to :max.', ['max' => self::MAX_QUANTITY]);
                $quantity = 1;
            } elseif ($quantity > 1 && ($row['serial'] !== '' || $row['inventory'] !== '')) {
                $errors[] = __('A row with a serial or inventory number is one device: leave the quantity empty.');
            }
            $row['quantity'] = $quantity;

            $price = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], $r['price']);
            if ($price !== '' && (! is_numeric($price) || $price < 0)) {
                $errors[] = __('Price must be a number.');
            }
            $row['price'] = $price !== '' && is_numeric($price) && $price >= 0 ? (float) $price : null;

            $out[$line] = $row + ['errors' => $errors];
        }

        $this->duplicates($out);

        $live = array_filter($out, fn ($r) => ! $r['skip']);
        $ready = array_filter($live, fn ($r) => ! $r['errors']);

        return ['rows' => $out, 'ask' => $ask, 'devices' => (int) array_sum(array_column($ready, 'quantity')),
            'ready' => count($ready), 'bad' => count($live) - count($ready), 'skipped' => count($out) - count($live)];
    }

    /** Serials (per model) and inventory numbers repeated in the file or already registered in the company. */
    private function duplicates(array &$rows): void
    {
        $live = array_filter($rows, fn ($r) => ! $r['skip']);
        $serials = array_values(array_filter(array_column($live, 'serial')));
        $numbers = array_values(array_filter(array_column($live, 'inventory')));
        $taken = $serials ? Asset::whereIn('serial', $serials)->get(['product_id', 'serial'])->map(fn ($a) => $a->product_id.'|'.$a->serial)->flip() : collect();
        $used = $numbers ? Asset::whereIn('inventory_number', $numbers)->pluck('inventory_number')->flip() : collect();
        $seenSerial = $seenNumber = [];

        foreach ($rows as $line => &$row) {
            if ($row['skip']) {
                continue;
            }
            if ($row['serial'] !== '' && $row['product_id']) {
                $key = $row['product_id'].'|'.$row['serial'];
                if (isset($seenSerial[$key])) {
                    $row['errors'][] = __('Repeated in the file (line :line).', ['line' => $seenSerial[$key]]);
                } elseif ($taken->has($key)) {
                    $row['errors'][] = __('Already registered.');
                }
                $seenSerial[$key] ??= $line;
            }
            if ($row['inventory'] !== '') {
                if (isset($seenNumber[$row['inventory']])) {
                    $row['errors'][] = __('Repeated in the file (line :line).', ['line' => $seenNumber[$row['inventory']]]);
                } elseif ($used->has($row['inventory'])) {
                    $row['errors'][] = __('This inventory number is already used.');
                }
                $seenNumber[$row['inventory']] ??= $line;
            }
        }
    }

    /** Draft lines of the rows without errors: a row with a quantity becomes that many devices. */
    public function lines(array $checked): array
    {
        $lines = [];
        foreach ($checked as $row) {
            if ($row['skip'] || $row['errors']) {
                continue;
            }
            for ($i = 0; $i < $row['quantity']; $i++) {
                $id = strtolower((string) Str::ulid());
                $lines[] = ['product_id' => $row['product_id'], 'id' => $id, 'inventory' => $row['inventory'] !== '' ? $row['inventory'] : strtoupper($id),
                    'serial' => $row['serial'], 'price' => $row['price'], 'place' => $row['place'], 'employee_id' => $row['employee_id'], 'faulty' => $row['faulty'] ? 1 : null];
            }
        }

        return $lines;
    }

    /** @return array<string, string> "w:<id>" / "b:<id>" => name, only places the user may use */
    public function places(User $user): array
    {
        return Warehouse::visibleTo($user)->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['w:'.$id => $n])
            ->merge(Branch::visibleTo($user)->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['b:'.$id => $n]))->all();
    }
}

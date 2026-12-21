<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Product;
use App\Models\StockCorrection;
use App\Models\Warehouse;
use App\Services\StockImport;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Correction documents, one type each: an opening balance (devices the company
 * already has, at warehouses or branches; typed or from an Excel/1C file) or a
 * write-off of missing devices. Draft -> posted like receipts; the rules are in
 * StockService::saveCorrection()/postCorrection()/unpostCorrection().
 */
class CorrectionController extends Controller
{
    /** Columns of the import file. */
    public const IMPORT_COLUMNS = ['model', 'serial', 'inventory_number', 'place', 'responsible', 'price', 'faulty'];

    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['type' => ['nullable', Rule::in(StockCorrection::TYPES)], 'status' => ['nullable', Rule::in([StockCorrection::DRAFT, StockCorrection::POSTED])]]);

        return view('corrections.index', [
            'corrections' => StockCorrection::with('user')->withCount('lines')
                ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->latest('date')->latest('number')->paginate(50)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('stock.correct');

        return $this->form($request, null, in_array($request->query('type'), StockCorrection::TYPES, true) ? $request->query('type') : StockCorrection::OPENING);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('stock.correct');
        $type = $request->validate(['type' => ['required', Rule::in(StockCorrection::TYPES)]])['type'];

        return $this->save($request, null, $type);
    }

    public function show(StockCorrection $correction): View
    {
        $names = $correction->isDraft() ? Product::whereKey(array_column($correction->lines ?? [], 'product_id'))->pluck('name', 'id') : collect();
        $draftAssets = $correction->isDraft() && $correction->type === StockCorrection::WRITE_OFF
            ? Asset::whereKey(array_column($correction->lines ?? [], 'asset_id'))->with(['product', 'warehouse', 'branch'])->get()->keyBy('id') : collect();

        return view('corrections.show', [
            'doc' => $correction->load('user'),
            'lines' => $correction->lines()->with(['asset' => fn ($q) => $q->withoutGlobalScope('tenant')->with(['product', 'warehouse', 'branch'])])->get(),
            'names' => $names, 'draftAssets' => $draftAssets, 'places' => $this->placeNames(), 'people' => Employee::pluck('name', 'id'),
        ]);
    }

    public function edit(Request $request, StockCorrection $correction): View|RedirectResponse
    {
        Gate::authorize('stock.correct');
        if (! $correction->isDraft()) {
            return redirect()->route('corrections.show', $correction);
        }

        return $this->form($request, $correction, $correction->type);
    }

    public function update(Request $request, StockCorrection $correction): RedirectResponse
    {
        Gate::authorize('stock.correct');

        return $this->save($request, $correction, $correction->type);
    }

    public function post(Request $request, StockCorrection $correction): RedirectResponse
    {
        Gate::authorize('stock.correct');
        $this->stock->postCorrection($correction, $request->user());

        return redirect()->route('corrections.show', $correction)->with('status', __('Document :code posted.', ['code' => $correction->code()]));
    }

    public function unpost(Request $request, StockCorrection $correction): RedirectResponse
    {
        Gate::authorize('stock.correct');
        $this->stock->unpostCorrection($correction, $request->user());

        return redirect()->route('corrections.show', $correction)->with('status', __('Document :code is a draft again.', ['code' => $correction->code()]));
    }

    public function destroy(StockCorrection $correction): RedirectResponse
    {
        Gate::authorize('stock.correct');
        $this->stock->deleteCorrection($correction);

        return redirect()->route('corrections.index')->with('status', __('Draft :code deleted.', ['code' => $correction->code()]));
    }

    /** A device by serial, inventory number, ERP number or ID, for write-off lines (scanner). */
    public function lookup(Request $request): JsonResponse
    {
        Gate::authorize('stock.correct');
        $code = (string) $request->query('code', '');

        return response()->json(blank($code) ? [] : Asset::visibleTo($request->user())->identifiedBy($code)->with(['product', 'warehouse', 'branch'])->limit(10)->get()->map(fn ($a) => $this->device($a))->values());
    }

    /** Opening balance lines from an Excel/CSV file into the form (checked when posted). */
    public function import(Request $request, StockImport $import): RedirectResponse
    {
        Gate::authorize('stock.correct');
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx']]);
        $file = $request->file('file');
        $user = $request->user();
        $rows = $import->read($file->getRealPath(), $file->getClientOriginalExtension() === 'xlsx' ? 'xlsx' : 'csv', self::IMPORT_COLUMNS);

        $products = Product::all();
        $warehouses = Warehouse::visibleTo($user)->get();
        $branches = Branch::visibleTo($user)->get();
        $employees = Employee::active()->get();
        $find = fn ($list, $name, $field = 'name') => $list->first(fn ($m) => mb_strtolower(trim((string) $m->{$field})) === mb_strtolower(trim((string) $name)));

        $lines = $skipped = [];
        foreach (array_values($rows) as $n => $r) {
            $product = $find($products, $r['model'] ?? '') ?? $find($products, $r['model'] ?? '', 'part_number');
            if (! $product) {
                $skipped[] = __('Line :n: :message', ['n' => $n + 1, 'message' => __('model ":model" is not in the catalog', ['model' => $r['model'] ?? ''])]);

                continue;
            }
            $place = ($w = $find($warehouses, $r['place'] ?? '')) ? 'w:'.$w->id : (($b = $find($branches, $r['place'] ?? '')) ? 'b:'.$b->id : '');
            if (! $place) {
                $skipped[] = __('Line :n: :message', ['n' => $n + 1, 'message' => __('place ":place" not found, choose it in the line', ['place' => $r['place'] ?? ''])]);
            }
            $id = strtolower((string) Str::ulid());
            $price = str_replace([' ', ','], ['', '.'], (string) ($r['price'] ?? ''));
            $person = $find($employees, $r['responsible'] ?? '');
            if (filled($r['responsible'] ?? null) && ! $person) {
                $skipped[] = __('Line :n: :message', ['n' => $n + 1, 'message' => __('employee ":name" not found, choose them in the line', ['name' => $r['responsible']])]);
            }
            $lines[] = [
                'product_id' => $product->id, 'id' => $id, 'inventory' => filled($r['inventory_number'] ?? null) ? trim((string) $r['inventory_number']) : strtoupper($id),
                'serial' => trim((string) ($r['serial'] ?? '')), 'place' => $place, 'employee_id' => $person?->id,
                'price' => is_numeric($price) ? $price : null,
                'faulty' => in_array(mb_strtolower(trim((string) ($r['faulty'] ?? ''))), ['1', 'yes', 'ha', 'да', 'faulty'], true) ? 1 : null,
            ];
        }

        return redirect()->route('corrections.create', ['type' => StockCorrection::OPENING])
            ->withInput(['lines' => $lines, 'date' => today()->toDateString()])
            ->with('status', __('Lines from the file: :count. Check them and save.', ['count' => count($lines)]))
            ->withErrors($skipped ? ['file' => implode(' ', $skipped)] : []);
    }

    public function template()
    {
        Gate::authorize('stock.correct');

        return response()->streamDownload(function () {
            echo "\u{FEFF}".implode(';', self::IMPORT_COLUMNS)."\n";
            echo "ATOL 30F;00106712345678;;Chilonzor;Dilnoza;3500000;\n";
        }, 'ventory-opening-balance.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function form(Request $request, ?StockCorrection $doc, string $type): View
    {
        $user = $request->user();
        $lines = old('lines', $doc?->lines ?? []);
        $known = $type === StockCorrection::WRITE_OFF && $lines
            ? Asset::visibleTo($user)->whereKey(array_column($lines, 'asset_id'))->with(['product', 'warehouse', 'branch'])->get()->map(fn ($a) => $this->device($a))->keyBy('id')
            : collect();

        return view('corrections.form', [
            'doc' => $doc, 'type' => $type, 'lines' => array_values((array) $lines), 'known' => $known,
            'products' => Product::orderBy('name')->get(['id', 'name', 'part_number']),
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name', 'position']),
            'places' => [
                __('Warehouses') => Warehouse::visibleTo($user)->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['w:'.$id => $n])->all(),
                __('Branches') => Branch::visibleTo($user)->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['b:'.$id => $n])->all(),
            ],
        ]);
    }

    /** Save draft, or save and post at once (nothing is kept when posting fails). */
    private function save(Request $request, ?StockCorrection $doc, string $type): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'save' => ['nullable', Rule::in(['draft', 'post'])],
            'lines' => ['array', 'max:2000'],
            'lines.*.product_id' => ['nullable', 'string'],
            'lines.*.id' => ['nullable', 'string', 'max:26'],
            'lines.*.inventory' => ['nullable', 'string', 'max:50'],
            'lines.*.serial' => ['nullable', 'string', 'max:100'],
            'lines.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'lines.*.place' => ['nullable', 'string', 'max:30'],
            'lines.*.faulty' => ['nullable', 'boolean'],
            'lines.*.employee_id' => ['nullable', 'string', 'max:26'],
            'lines.*.asset_id' => ['nullable', 'string', 'max:26'],
            'lines.*.reason' => ['nullable', 'string', 'max:500'],
        ]);
        $user = $request->user();
        $post = ($data['save'] ?? 'draft') === 'post';

        $doc = DB::transaction(function () use ($doc, $type, $data, $user, $post) {
            $doc = $this->stock->saveCorrection($doc, $type, $data, $data['lines'] ?? [], $user);

            return $post ? $this->stock->postCorrection($doc, $user) : $doc;
        });

        return redirect()->route('corrections.show', $doc)->with('status', $post
            ? __('Document :code posted.', ['code' => $doc->code()])
            : __('Draft :code saved.', ['code' => $doc->code()]));
    }

    /** "w:<id>" / "b:<id>" => name, for draft lines. */
    private function placeNames(): array
    {
        return Warehouse::pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['w:'.$id => $n])
            ->merge(Branch::pluck('name', 'id')->mapWithKeys(fn ($n, $id) => ['b:'.$id => $n]))->all();
    }

    private function device(Asset $a): array
    {
        return ['id' => $a->id, 'product_id' => $a->product_id, 'model' => $a->product?->name, 'serial' => $a->serial,
            'inventory' => $a->inventory_number, 'status' => $a->statusLabel(), 'place' => $a->warehouse?->name ?? $a->branch?->name];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Product;
use App\Models\StockCorrection;
use App\Models\Warehouse;
use App\Services\CorrectionImport;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
    /** Session key of an uploaded opening-balance file while it is matched and previewed. */
    private const IMPORT = 'correction_import';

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

    /** Opening balance from Excel: the page shows the upload form, or the file being matched and previewed. */
    public function import(Request $request, CorrectionImport $import): View
    {
        Gate::authorize('stock.correct');
        $state = $request->session()->get(self::IMPORT);
        $user = $request->user();

        return view('corrections.import', [
            'file' => $state['file'] ?? null,
            'check' => $state ? $import->check($state['rows'], $state['map'], $user) : null,
            'map' => $state['map'] ?? [],
            'products' => Product::orderBy('name')->get(['id', 'name', 'part_number']),
            'places' => [__('Warehouses') => array_filter($import->places($user), fn ($k) => $k[0] === 'w', ARRAY_FILTER_USE_KEY),
                __('Branches') => array_filter($import->places($user), fn ($k) => $k[0] === 'b', ARRAY_FILTER_USE_KEY)],
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name', 'position']),
        ]);
    }

    /** Read the file and keep its rows for the preview. Nothing is saved to stock. */
    public function upload(Request $request, CorrectionImport $import): RedirectResponse
    {
        Gate::authorize('stock.correct');
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx']]);
        $file = $request->file('file');
        $rows = $import->read($file->getRealPath(), strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv');
        if (! $rows) {
            return back()->withErrors(['file' => __('The file has no rows. The first row must hold the column names.')]);
        }
        $request->session()->put(self::IMPORT, ['file' => mb_substr($file->getClientOriginalName(), 0, 120), 'rows' => $rows, 'map' => ['model' => [], 'place' => [], 'responsible' => []]]);

        return redirect()->route('corrections.import');
    }

    /** Answers for names the file has and Ventory doesn't: one per name, used for every row with it. */
    public function match(Request $request, CorrectionImport $import): RedirectResponse
    {
        Gate::authorize('stock.correct');
        $state = $request->session()->get(self::IMPORT);
        abort_unless($state, 404);
        $data = $request->validate([
            'model' => ['array'], 'model.*.name' => ['nullable', 'string', 'max:255'],
            'model.*.to' => ['nullable', Rule::in([CorrectionImport::SKIP, ...Product::pluck('id')->all()])],
            'place' => ['array'], 'place.*.name' => ['nullable', 'string', 'max:255'],
            'place.*.to' => ['nullable', Rule::in([CorrectionImport::SKIP, ...array_keys($import->places($request->user()))])],
            'responsible' => ['array'], 'responsible.*.name' => ['nullable', 'string', 'max:255'],
            'responsible.*.to' => ['nullable', Rule::in([CorrectionImport::NOBODY, ...Employee::active()->pluck('id')->all()])],
        ]);
        foreach (['model', 'place', 'responsible'] as $kind) {
            foreach ($data[$kind] ?? [] as $answer) {
                if (filled($answer['to'] ?? null)) {
                    $state['map'][$kind][CorrectionImport::key((string) ($answer['name'] ?? ''))] = $answer['to'];
                }
            }
        }
        $request->session()->put(self::IMPORT, $state);

        return redirect()->route('corrections.import');
    }

    /** Make the draft from the rows without errors; the rest stay out. It is checked again when posted. */
    public function load(Request $request, CorrectionImport $import): RedirectResponse
    {
        Gate::authorize('stock.correct');
        $state = $request->session()->get(self::IMPORT);
        abort_unless($state, 404);
        $lines = $import->lines($import->check($state['rows'], $state['map'], $request->user())['rows']);
        if (! $lines) {
            return back()->with('error', __('No row is ready yet. Match the names or fix the file and upload it again.'));
        }
        if (count($lines) > CorrectionImport::MAX_DEVICES) {
            return back()->with('error', __('One document holds up to :max devices; the file gives :count. Split the file.', ['max' => CorrectionImport::MAX_DEVICES, 'count' => count($lines)]));
        }
        $doc = $this->stock->saveCorrection(null, StockCorrection::OPENING, ['date' => today(), 'comment' => __('From the file :name', ['name' => $state['file']])], $lines, $request->user());
        $request->session()->forget(self::IMPORT);

        return redirect()->route('corrections.edit', $doc)->with('status', __('Draft :code made from the file: :count devices. Check it and post.', ['code' => $doc->code(), 'count' => count($lines)]));
    }

    /** Forget the uploaded file. */
    public function forget(Request $request): RedirectResponse
    {
        Gate::authorize('stock.correct');
        $request->session()->forget(self::IMPORT);

        return redirect()->route('corrections.import');
    }

    public function template()
    {
        Gate::authorize('stock.correct');

        return response()->streamDownload(function () {
            echo "\u{FEFF}".implode(';', CorrectionImport::COLUMNS)."\n";
            echo "ATOL 30F;;00106712345678;;Chilonzor;Dilnoza;3500000;\n";
            echo "ATOL 30F;12;;;Central warehouse;;3500000;\n";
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

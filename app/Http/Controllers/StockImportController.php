<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Services\StockImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Receive units from a CSV/Excel file: upload → preview with every row
 * checked → import the rows without errors. The checked rows wait in the
 * session between the two steps.
 */
class StockImportController extends Controller
{
    public function __construct(private StockImport $import)
    {
        $this->middleware('can:stock.manage');
    }

    public function create(): View
    {
        return view('stock.import', ['rows' => null, 'warehouses' => Warehouse::orderBy('name')->get(['id', 'name'])]);
    }

    public function preview(Request $request): View
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'string', Rule::exists('locations', 'id')->where('type', 'warehouse')->where('holding_id', $request->user()->holding_id)],
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx'],
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $rows = $this->import->preview($file->getRealPath(), $extension);

        $token = (string) Str::ulid();
        $request->session()->put("stock-import.$token", ['warehouse_id' => $data['warehouse_id'], 'rows' => $rows]);

        return view('stock.import', [
            'rows' => $rows,
            'token' => $token,
            'warehouse' => Warehouse::findOrFail($data['warehouse_id']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['token' => ['required', 'string']]);
        $pending = $request->session()->pull('stock-import.'.$request->input('token'));
        abort_unless($pending, 410, __('The preview has expired. Upload the file again.'));

        $count = $this->import->commit($pending['rows'], Warehouse::findOrFail($pending['warehouse_id']), $request->user());

        return redirect()->route('stock.index')->with('status', __(':count units received.', ['count' => $count]));
    }

    /** An empty file with the right columns. */
    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "\u{FEFF}".implode(';', StockImport::COLUMNS)."\n";
            echo "ATOL 30F;00106712345678;;15.03.2026;2500000;15.03.2028;POS Market;INV-2026/15\n";
        }, 'ventory-import.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

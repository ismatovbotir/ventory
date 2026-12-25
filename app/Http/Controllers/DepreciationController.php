<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\Depreciation;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** "Depreciation": what the company's devices cost, lost and are worth in a month, by category, place or device. */
class DepreciationController extends Controller
{
    public const TABS = ['category', 'place', 'devices', 'skipped'];

    public function index(Request $request, Depreciation $depreciation): View|StreamedResponse
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'tab' => ['nullable', Rule::in(self::TABS)],
            'export' => ['nullable', Rule::in(['csv'])],
        ]) + ['month' => today()->format('Y-m'), 'tab' => 'category'];
        $month = Carbon::createFromFormat('!Y-m', $filters['month']);
        $report = $depreciation->report($request->user(), $month);

        if (($filters['export'] ?? null) === 'csv') {
            return $this->csv($report['rows'], $filters['month']);
        }

        $group = fn (callable $key, callable $label) => $report['rows']->groupBy($key)
            ->map(fn ($rows) => ['label' => $label($rows->first()['asset'])] + Depreciation::sum($rows))->sortByDesc('residual')->values();

        return view('depreciation.index', [
            'filters' => $filters,
            'month' => $month,
            'totals' => $report['totals'],
            'skipped' => $report['skipped'],
            'groups' => match ($filters['tab']) {
                'category' => $group(fn ($r) => $r['asset']->product->category_id, fn (Asset $a) => $a->product->category?->label() ?? '—'),
                'place' => $group(fn ($r) => $r['asset']->warehouse_id ?? $r['asset']->branch_id, fn (Asset $a) => ($a->warehouse ?? $a->branch)?->name ?? '—'),
                default => collect(),
            },
            'rows' => $this->page($filters['tab'] === 'skipped' ? $report['skipped'] : $report['rows'], $request),
        ]);
    }

    private function page($items, Request $request): LengthAwarePaginator
    {
        $page = max(1, $request->integer('page', 1));

        return new LengthAwarePaginator($items->forPage($page, 50)->values(), $items->count(), 50, $page, ['path' => $request->url(), 'query' => $request->query()]);
    }

    /** The device list for a spreadsheet: semicolons and a BOM, so Excel opens it with the right letters. */
    private function csv($rows, string $month): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('Inventory number'), __('Serial number'), __('Model'), __('Category'), __('Location'), __('Purchase date'), __('Purchase price'),
                __('Depreciation, % per year'), __('Depreciated'), __('Residual value'), __('This month')], ';');
            foreach ($rows as $r) {
                $a = $r['asset'];
                fputcsv($out, [$a->inventory_number, $a->serial, $a->product->name, $a->product->category?->label(), $a->placeName(),
                    $a->purchase_date->format('d.m.Y'), $r['price'], $r['rate'], $r['accumulated'], $r['residual'], $r['this_month']], ';');
            }
            fclose($out);
        }, "depreciation-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

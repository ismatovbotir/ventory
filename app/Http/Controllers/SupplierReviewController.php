<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Holding;
use App\Models\SupplierReview;
use App\Services\ReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A supplier's ratings by retail chains. Rules are in ReviewService. */
class SupplierReviewController extends Controller
{
    public function __construct(private ReviewService $reviews) {}

    public function show(Request $request, string $supplier): View
    {
        $supplier = $this->supplier($request, $supplier);
        $reviews = SupplierReview::where('supplier_holding_id', $supplier->id)->latest('updated_at')->get();

        return view('companies.reviews', [
            'supplier' => $supplier,
            'company' => Company::withoutGlobalScope('tenant')->where('holding_id', $supplier->id)->oldest()->first(),
            'reviews' => $reviews,
            'authors' => Company::withoutGlobalScope('tenant')->whereIn('holding_id', $reviews->pluck('holding_id'))->oldest()->get()->unique('holding_id')->keyBy('holding_id'),
            'summary' => SupplierReview::summary([$supplier->id])[$supplier->id] ?? null,
            'mine' => $reviews->firstWhere('holding_id', $request->user()->holding_id),
            'mayRate' => $request->user()->can('purchasing.manage') && $this->reviews->mayRate($supplier, $request->user()),
            'mayReply' => $supplier->id === $request->user()->holding_id && $request->user()->can('offers.manage'),
        ]);
    }

    public function store(Request $request, string $supplier): RedirectResponse
    {
        abort_unless($request->user()->can('purchasing.manage'), 403);
        $supplier = $this->supplier($request, $supplier);
        $data = $request->validate(['stars' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:2000']]);
        $this->reviews->rate($supplier, $data['stars'], $data['comment'] ?? null, $request->user());

        return redirect()->route('companies.reviews', $supplier->id)->with('status', __('Thank you. Your rating is saved.'));
    }

    public function reply(Request $request, SupplierReview $review): RedirectResponse
    {
        abort_unless($request->user()->can('offers.manage'), 403);
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:2000']]);
        $this->reviews->reply($review, $data['reply'] ?? null, $request->user());

        return redirect()->route('companies.reviews', $review->supplier_holding_id)->with('status', __('Reply saved.'));
    }

    private function supplier(Request $request, string $id): Holding
    {
        $supplier = Holding::findOrFail($id);
        abort_unless($this->reviews->maySee($supplier, $request->user()), 404);

        return $supplier;
    }
}

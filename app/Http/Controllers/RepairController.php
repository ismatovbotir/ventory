<?php

namespace App\Http\Controllers;

use App\Models\ServiceLink;
use App\Models\ServiceRequest;
use App\Services\ServiceRequestService;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Service center: "Repair requests" from client chains, and connection requests. */
class RepairController extends Controller
{
    public function __construct(private ServiceRequestService $service) {}

    public function index(Request $request): View
    {
        $center = $request->user()->holding_id;
        $tab = $request->query('tab') === 'all' ? 'all' : 'open';

        return view('service.repairs', [
            'services' => (bool) $request->user()->holding?->services(),
            'tab' => $tab,
            'requests' => Tenant::asSystem(fn () => ServiceRequest::where('center_holding_id', $center)
                ->whereNot('status', ServiceRequest::CREATED) // not sent yet: the chain's draft
                ->when($tab === 'open', fn ($q) => $q->open())
                ->with(['asset.product', 'holding', 'link'])->latest()->paginate(50)->withQueryString()),
            'pending' => ServiceLink::where('center_holding_id', $center)->where('status', ServiceLink::PENDING)->with('holding')->get(),
            'clients' => ServiceLink::where('center_holding_id', $center)->active()->with(['holding', 'agreements'])->get(),
        ]);
    }

    public function link(Request $request, ServiceLink $link): RedirectResponse
    {
        Gate::authorize('service.partners');
        $answer = $request->validate(['answer' => ['required', 'in:accept,decline,end']])['answer'];

        $answer === 'end' ? $this->service->endLink($link, $request->user()) : $this->service->answerLink($link, $answer === 'accept', $request->user());

        return back()->with('status', __('Saved.'));
    }
}

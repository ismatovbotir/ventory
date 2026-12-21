<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Holding;
use App\Models\Ticket;
use App\Services\TicketService;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The page a device's QR label opens, no login: the device, the company's contact, and a short form
 * to report a problem or ask for consumables. It opens a ticket (source "qr") for the device's branch.
 */
class PublicDeviceController extends Controller
{
    public function show(string $token): View
    {
        $asset = $this->find($token);

        return view('labels.public', ['asset' => $asset, 'company' => $asset->holding->company, 'usable' => $this->usable($asset)]);
    }

    public function store(Request $request, string $token, TicketService $tickets): RedirectResponse
    {
        $asset = $this->find($token);
        abort_unless($this->usable($asset), 404);
        $data = $request->validate([
            'type' => ['required', Rule::in([Ticket::DEVICE, Ticket::CONSUMABLES])],
            'contact_name' => ['required', 'string', 'max:100'],
            'contact_phone' => ['required', 'string', 'max:30', 'regex:/^[+\d\s()-]{7,30}$/'],
            'description' => ['nullable', 'required_if:type,device', 'string', 'max:2000'],
        ], ['description.required_if' => __('Describe the problem.')]);

        $ticket = Tenant::asSystem(fn () => $tickets->open($data + ['asset_id' => $asset->id], null, 'qr', $asset->holding_id));

        return redirect()->route('device.public', $token)->with('status', __('Thank you. Request :code is sent, we will contact you.', ['code' => $ticket->code()]));
    }

    private function find(string $token): Asset
    {
        $asset = Tenant::asSystem(fn () => Asset::with(['product.brand', 'holding.company', 'branch'])->where('label_token', $token)->first());
        abort_unless($asset && $asset->holding?->status === Holding::ACTIVE, 404);

        return $asset;
    }

    /** Requests are possible for a device installed at a branch. */
    private function usable(Asset $asset): bool
    {
        return $asset->status === Asset::INSTALLED && $asset->branch_id !== null;
    }
}

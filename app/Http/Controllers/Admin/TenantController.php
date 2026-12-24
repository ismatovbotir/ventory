<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Holding;
use App\Models\Role;
use App\Services\Capabilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Super admin: every company (tenant) on the platform, with approval.
 */
class TenantController extends Controller
{
    public const STATUSES = [Holding::PENDING, Holding::ACTIVE, Holding::REJECTED, Holding::DRAFT];

    public function index(Request $request): View
    {
        $request->validate(['status' => ['nullable', Rule::in([...self::STATUSES, 'requests'])]]);
        $status = $request->query('status');

        $tenants = Holding::query()
            ->with(['company', 'users' => fn ($q) => $q->whereHas('role', fn ($r) => $r->where('key', Role::OWNER))])
            ->withCount('users')
            ->when($status === 'requests', fn ($q) => $q->where(fn ($w) => $w->where('sells', Holding::PENDING)->orWhere('services', Holding::PENDING)))
            ->when($status && $status !== 'requests', fn ($q) => $q->where('status', $status))
            // Companies waiting for review first.
            ->orderByRaw('case when status = ? then 0 else 1 end', [Holding::PENDING])
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $counts = Holding::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $requests = Capabilities::waiting();

        return view('admin.tenants.index', compact('tenants', 'counts', 'status', 'requests'));
    }

    public function approve(Holding $holding): RedirectResponse
    {
        abort_unless($holding->company, 422, __('The company has not filled in its profile yet.'));

        $holding->approve();

        return back()->with('status', __('Company approved: :name', ['name' => $holding->name]));
    }

    public function reject(Holding $holding): RedirectResponse
    {
        $holding->update(['status' => Holding::REJECTED, 'approved_at' => null]);

        return back()->with('status', __('Company rejected: :name', ['name' => $holding->name]));
    }

    /** "We sell" or "We provide service" asked on Company profile. */
    public function approveCapability(Holding $holding, string $kind, Capabilities $capabilities): RedirectResponse
    {
        $capabilities->approve($holding, $kind);

        return back()->with('status', __('Approved: :name', ['name' => $holding->name]));
    }

    public function rejectCapability(Request $request, Holding $holding, string $kind, Capabilities $capabilities): RedirectResponse
    {
        $capabilities->reject($holding, $kind, (string) $request->validate(['reason' => ['required', 'string', 'max:255']])['reason']);

        return back()->with('status', __('Rejected: :name', ['name' => $holding->name]));
    }
}

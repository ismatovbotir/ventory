<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Holding;
use App\Models\Role;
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
        $request->validate(['status' => ['nullable', Rule::in(self::STATUSES)]]);
        $status = $request->query('status');

        $tenants = Holding::query()
            ->with(['company', 'users' => fn ($q) => $q->whereHas('role', fn ($r) => $r->where('key', Role::OWNER))])
            ->withCount('users')
            ->when($status, fn ($q) => $q->where('status', $status))
            // Companies waiting for review first.
            ->orderByRaw('case when status = ? then 0 else 1 end', [Holding::PENDING])
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $counts = Holding::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.tenants.index', compact('tenants', 'counts', 'status'));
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
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportRequest;
use App\Services\SupportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Super admin: messages from every company. */
class SupportController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(SupportRequest::STATUSES)]])['status'] ?? null;

        return view('admin.support.index', [
            'requests' => SupportRequest::with(['user.role', 'holding.company', 'messages'])
                ->when($status, fn ($q) => $q->where('status', $status))
                ->orderByRaw('case when status = ? then 0 else 1 end', [SupportRequest::NEW])->latest('updated_at')
                ->paginate(25)->withQueryString(),
            'counts' => SupportRequest::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'status' => $status,
        ]);
    }

    public function show(SupportRequest $support): View
    {
        return view('support.show', ['doc' => $support->load(['user.role', 'holding.company', 'messages.user']), 'admin' => true]);
    }

    public function answer(Request $request, SupportRequest $support, SupportService $service): RedirectResponse
    {
        $service->answer($support, $request->user(), $request->validate(['body' => ['required', 'string', 'max:5000']])['body']);

        return redirect()->route('admin.support.show', $support)->with('status', __('Answer sent.'));
    }

    public function close(SupportRequest $support): RedirectResponse
    {
        $support->update(['status' => SupportRequest::CLOSED]);

        return redirect()->route('admin.support.index')->with('status', __('Closed: :code', ['code' => $support->code()]));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\SupportRequest;
use App\Services\SupportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A company's side of support: the "Write to Ventory" window on every page, and the answers. Open before approval too. */
class SupportController extends Controller
{
    public function __construct(private SupportService $support) {}

    public function index(Request $request): View
    {
        return view('support.index', [
            'requests' => SupportRequest::visibleTo($request->user())->with(['user', 'messages'])->latest('updated_at')->paginate(25),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('support', [
            'support_message' => ['required', 'string', 'max:5000'],
            'page' => ['nullable', 'string', 'max:500'],
        ]);
        $doc = $this->support->open($request->user(), $data['support_message'], $data['page'] ?? null);

        // Stay on the page: the message was a side step.
        return back()->with('status', __('Sent to Ventory: :code. The answer comes to "Messages to Ventory".', ['code' => $doc->code()]));
    }

    public function show(Request $request, string $support): View
    {
        $doc = $this->find($request, $support);
        if ($doc->user_id === $request->user()->id && $doc->isUnread()) {
            SupportRequest::withoutTimestamps(fn () => $doc->update(['read_at' => now()]));
        }

        return view('support.show', ['doc' => $doc->load(['user', 'messages.user']), 'admin' => false]);
    }

    public function reply(Request $request, string $support): RedirectResponse
    {
        $doc = $this->find($request, $support);
        $this->support->write($doc, $request->user(), $request->validate(['body' => ['required', 'string', 'max:5000']])['body']);

        return redirect()->route('support.show', $doc);
    }

    private function find(Request $request, string $id): SupportRequest
    {
        return SupportRequest::visibleTo($request->user())->findOrFail($id);
    }
}

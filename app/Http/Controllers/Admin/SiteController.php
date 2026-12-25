<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Support\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The public site's contact details and the messages guests send from its Contacts page. */
class SiteController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'contacts' ? 'contacts' : 'messages';

        return view('admin.site.index', [
            'tab' => $tab,
            'contacts' => SiteSettings::all(),
            'messages' => ContactMessage::orderByRaw('handled_at is not null')->latest()->paginate(30)->withQueryString(),
            'waiting' => ContactMessage::whereNull('handled_at')->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        SiteSettings::save($request->validate([
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:190'],
            'telegram' => ['nullable', 'string', 'max:100', 'regex:~^(?:(?:https?://)?t\.me/[A-Za-z0-9_+]{3,64}/?|@?[A-Za-z0-9_]{3,64})$~'],
            'address' => ['nullable', 'string', 'max:300'],
            'hours' => ['nullable', 'string', 'max:120'],
        ]));

        return redirect()->route('admin.site.index', ['tab' => 'contacts'])->with('status', __('Contacts saved.'));
    }

    public function handle(Request $request, ContactMessage $message): RedirectResponse
    {
        $message->update(['handled_at' => $message->handled_at ?? now(), 'handled_by' => $message->handled_by ?? $request->user()->id]);

        return back()->with('status', __('Message marked as handled.'));
    }
}

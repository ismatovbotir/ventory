<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Support\Seo;
use App\Support\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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

    public function seo(): View
    {
        return view('admin.site.seo', ['seo' => SiteSettings::seo()]);
    }

    public function saveSeo(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...collect(Seo::LOCALES)->flatMap(fn ($l) => ["seo_title_$l" => ['nullable', 'string', 'max:70'], "seo_description_$l" => ['nullable', 'string', 'max:200']])->all(),
            'seo_index' => ['nullable', 'boolean'],
            'seo_ai' => ['nullable', 'boolean'],
            'seo_google' => ['nullable', 'regex:/^[A-Za-z0-9_\-]{10,100}$/'],
            'seo_yandex' => ['nullable', 'regex:/^[A-Za-z0-9]{10,100}$/'],
            // The picture shown when a page is shared. SVG is refused: it can carry scripts.
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
        ]);
        $values = collect(SiteSettings::SEO)->mapWithKeys(fn ($key) => [$key => $data[$key] ?? null])
            ->merge(['seo_index' => $request->boolean('seo_index') ? '1' : '0', 'seo_ai' => $request->boolean('seo_ai') ? '1' : '0'])->all();

        $old = SiteSettings::seo()['seo_image'];
        $values['seo_image'] = $old;
        if ($request->hasFile('image') || $request->boolean('remove_image')) {
            $old && Storage::disk('public')->delete($old);
            $values['seo_image'] = $request->hasFile('image') ? $request->file('image')->store('site', 'public') : null;
        }
        SiteSettings::save($values, SiteSettings::SEO);

        return redirect()->route('admin.seo.edit')->with('status', __('SEO settings saved.'));
    }

    public function handle(Request $request, ContactMessage $message): RedirectResponse
    {
        $message->update(['handled_at' => $message->handled_at ?? now(), 'handled_by' => $message->handled_by ?? $request->user()->id]);

        return back()->with('status', __('Message marked as handled.'));
    }
}

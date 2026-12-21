<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Models\Translation;
use App\Support\TranslationOverrides;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Super admin: edit every interface text in all languages (overrides lang/*.json). */
class TranslationController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'show' => ['nullable', 'in:edited,untranslated']]);
        $files = collect(SetLocale::LOCALES)->mapWithKeys(fn ($l) => [$l => TranslationOverrides::file($l)]);
        $edited = TranslationOverrides::all();
        $rows = collect($files['en'])->keys()->map(function (string $key) use ($files, $edited) {
            $values = [];
            foreach (SetLocale::LOCALES as $l) {
                $values[$l] = $edited[$l][$key] ?? $files[$l][$key] ?? '';
            }

            return ['key' => $key, 'values' => $values, 'edited' => array_keys(array_filter(array_map(fn ($l) => isset($edited[$l][$key]), array_combine(SetLocale::LOCALES, SetLocale::LOCALES))))];
        });

        $term = mb_strtolower($filters['q'] ?? '');
        $rows = $rows->filter(function ($row) use ($term, $filters) {
            if ($term !== '' && ! str_contains(mb_strtolower($row['key'].' '.implode(' ', $row['values'])), $term)) {
                return false;
            }

            return match ($filters['show'] ?? null) {
                'edited' => $row['edited'] !== [],
                // Probably not translated yet: Kazakh or Tajik equal to Russian or English (a text with letters).
                'untranslated' => preg_match('/\p{L}{3}/u', $row['values']['en'])
                    && collect(['kk', 'tg'])->contains(fn ($l) => in_array($row['values'][$l], [$row['values']['ru'], $row['values']['en']], true)),
                default => true,
            };
        })->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $editKey = $request->query('edit');

        return view('admin.translations.index', [
            'rows' => new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE), $rows->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'filters' => $filters,
            'locales' => SetLocale::LOCALES,
            'files' => $files,
            'editing' => $editKey !== null && isset($files['en'][$editKey]) ? $rows->firstWhere('key', $editKey) ?? $this->row($editKey, $files, $edited) : null,
            'editedCount' => Translation::distinct('key_hash')->count('key_hash'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string'],
            'values' => ['array'],
            'values.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $key = $data['key'];
        abort_unless(array_key_exists($key, TranslationOverrides::file('en')), 404);

        // Placeholders (:count, :name…) must stay as in the English text, or the app shows broken sentences.
        $needed = TranslationOverrides::placeholders($key);
        $errors = [];
        foreach ($data['values'] ?? [] as $locale => $value) {
            if (filled($value) && in_array($locale, SetLocale::LOCALES, true) && TranslationOverrides::placeholders($value) !== $needed) {
                $errors['values.'.$locale] = __('Keep the placeholders as in the original: :list', ['list' => $needed ? ':'.implode(', :', $needed) : '—']);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        TranslationOverrides::save($key, $data['values'] ?? [], $request->user());

        return redirect()->route('admin.translations.index', $request->only('q', 'show', 'page'))->with('status', __('Saved.'));
    }

    public function reset(Request $request): RedirectResponse
    {
        TranslationOverrides::reset((string) $request->input('key'));

        return redirect()->route('admin.translations.index', $request->only('q', 'show', 'page'))->with('status', __('Back to the original texts.'));
    }

    private function row(string $key, $files, array $edited): array
    {
        $values = [];
        foreach (SetLocale::LOCALES as $l) {
            $values[$l] = $edited[$l][$key] ?? $files[$l][$key] ?? '';
        }

        return ['key' => $key, 'values' => $values, 'edited' => array_values(array_filter(SetLocale::LOCALES, fn ($l) => isset($edited[$l][$key])))];
    }
}

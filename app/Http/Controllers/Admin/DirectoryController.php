<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\Directories;
use App\Support\Icons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Super admin: system directories (categories, brands, countries, regions,
 * cities). One controller for all of them, configured in App\Support\Directories.
 */
class DirectoryController extends Controller
{
    public function index(Request $request, string $type): View
    {
        $dir = Directories::get($type);
        $model = $dir['model'];
        $names = $dir['names'];

        $sort = in_array('ru', $names, true) ? 'ru' : $names[0];
        $query = $model::query();

        if (($dir['parent']['topLevel'] ?? false) && ! $request->filled('parent')) {
            // A tree in one table: each parent followed by its own children.
            $table = (new $model)->getTable();
            $column = $dir['parent']['column'];
            $query->orderByRaw("coalesce((select p.{$sort} from {$table} p where p.id = {$table}.{$column}), {$table}.{$sort})")
                ->orderByRaw("{$table}.{$column} is not null");
        }

        $query->orderBy($sort);
        if (! empty($dir['categories'])) {
            $query->with('categories');
        }
        $parents = collect();

        if ($parent = $dir['parent']) {
            $parents = Directories::parentOptions($dir);
            $query->with($parent['relation']);

            if ($request->filled('parent')) {
                $query->where($parent['column'], $request->integer('parent'));
            }
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($names, $search) {
                foreach ($names as $column) {
                    $q->orWhere($column, 'like', "%{$search}%");
                }
            });
        }

        $editing = $request->filled('edit') ? $model::findOrFail($request->integer('edit')) : null;

        return view('admin.directories.index', [
            'dir' => $dir,
            // The brand's ticked categories, for the checkboxes.
            'ticked' => array_map('intval', (array) old('categories', ! empty($dir['categories']) && $editing ? $editing->categories->pluck('id')->all() : [])),
            'items' => $query->paginate(50)->withQueryString(),
            'parents' => $parents,
            'categoryTree' => empty($dir['categories']) ? null : Category::equipment()->whereNull('parent_id')->with('children')->get(),
            'editing' => $editing,
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $dir = Directories::get($type);
        $item = new $dir['model'];
        $this->save($request, $dir, $item);

        return redirect()->route('admin.directories.index', ['type' => $type])
            ->with('status', __('Added: :name', ['name' => $item->label()]));
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $dir = Directories::get($type);
        $item = $dir['model']::findOrFail($id);
        $this->save($request, $dir, $item);

        return redirect()->route('admin.directories.index', ['type' => $type])
            ->with('status', __('Saved: :name', ['name' => $item->label()]));
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        $dir = Directories::get($type);
        $item = $dir['model']::findOrFail($id);

        foreach ($dir['usedBy'] as $table => $column) {
            if (DB::table($table)->where($column, $id)->exists()) {
                return back()->with('error', __('":name" is in use and cannot be deleted.', ['name' => $item->label()]));
            }
        }

        $item->delete(); // also deletes its image (HasImage)

        return redirect()->route('admin.directories.index', ['type' => $type])
            ->with('status', __('Deleted: :name', ['name' => $item->label()]));
    }

    private function save(Request $request, array $dir, $item): void
    {
        $table = $item->getTable();
        $rules = [];

        foreach ($dir['names'] as $column) {
            $rules[$column] = ['required', 'string', 'max:255'];
        }
        if ($dir['names'] === ['name']) {
            $rules['name'][] = Rule::unique($table, 'name')->ignore($item->id);
        }

        if ($parent = $dir['parent']) {
            $exists = Rule::exists((new $parent['model'])->getTable(), 'id');
            if ($parent['topLevel']) {
                $exists->whereNull($parent['column']);
            }
            $rules[$parent['column']] = [
                $parent['required'] ? 'required' : 'nullable', 'integer', $exists,
                Rule::notIn(array_filter([$item->id])), // not its own parent
            ];
        }

        foreach (array_keys($dir['extra']) as $column) {
            $rules[$column] = $dir['rules'][$column] ?? ['nullable', 'integer', 'between:0,100'];
        }

        foreach ($dir['options'] ?? [] as $column => $option) {
            $rules[$column] = [$option['required'] ? 'required' : 'nullable', Rule::in(array_keys($option['values']))];
        }

        foreach (array_keys($dir['flags'] ?? []) as $column) {
            $rules[$column] = ['nullable', 'boolean'];
        }

        if ($dir['image']) {
            // No SVG: it can carry scripts.
            $rules['image'] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
            $rules['remove_image'] = ['nullable', 'boolean'];
        }

        if (! empty($dir['categories'])) {
            $rules['categories'] = ['nullable', 'array'];
            $rules['categories.*'] = ['integer', Rule::exists('categories', 'id')->whereNull('consumable_type')];
        }

        if (! empty($dir['icon'])) {
            $rules['icon'] = ['nullable', Rule::in(array_keys(Icons::all()))];
        }

        $data = $request->validate($rules);

        if ($parent && $item->exists && filled($data[$parent['column']] ?? null) && $parent['topLevel']
            && DB::table($table)->where($parent['column'], $item->id)->exists()) {
            throw ValidationException::withMessages([
                $parent['column'] => __('This category has subcategories, so it cannot become a subcategory itself.'),
            ]);
        }

        foreach (array_keys($dir['flags'] ?? []) as $column) {
            $data[$column] = $request->boolean($column); // an unticked box sends nothing
        }

        unset($data['image'], $data['remove_image'], $data['categories']);
        $item->fill($data);

        if ($dir['image']) {
            $old = $item->image;

            if ($request->hasFile('image')) {
                $item->image = $request->file('image')->store('directories/'.$dir['key'], 'public');
            } elseif ($request->boolean('remove_image')) {
                $item->image = null;
            }

            if ($old && $old !== $item->image) {
                Storage::disk('public')->delete($old);
            }
        }

        $item->save();

        if (! empty($dir['categories'])) {
            $item->categories()->sync($request->input('categories', []));
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceTemplate;
use App\Models\Product;
use App\Models\TestTool;
use App\Services\MaintenancePerformers;
use App\Services\MaintenanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * "Maintenance templates" of a company: the global ones (super admin), which
 * it can switch off or copy and change, and its own.
 */
class MaintenanceTemplateController extends Controller
{
    public function __construct(private MaintenanceService $maintenance) {}

    public function index(Request $request): View
    {
        $holding = $request->user()->holding_id;
        $templates = MaintenanceTemplate::with(['categories', 'products', 'steps', 'disabledBy' => fn ($q) => $q->where('holdings.id', $holding)])
            ->orderBy('ru')->get();

        // Who runs each test: shown when a service center is allowed at a branch.
        $performers = app(MaintenancePerformers::class);
        $branches = $performers->links($holding)->isEmpty() ? collect() : Branch::visibleTo($request->user())->pluck('id');

        return view('maintenance.templates.index', [
            'performers' => $branches->isEmpty() ? null : $templates->mapWithKeys(fn ($t) => [$t->id => $branches
                ->countBy(fn ($b) => $performers->at($holding, $t->id, $b)?->centerName() ?? __('Our staff'))]),
            'global' => $templates->filter->isGlobal(),
            'own' => $templates->reject->isGlobal(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('maintenance.manage');

        return $this->form(new MaintenanceTemplate(['is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('maintenance.manage');
        $data = $request->validate($this->maintenance->rules(false, $request->user()->holding_id));
        $template = $this->maintenance->saveTemplate(new MaintenanceTemplate(['holding_id' => $request->user()->holding_id]), $data, $request->user());

        return redirect()->route('mtemplates.index')->with('status', __('Saved: :name', ['name' => $template->label()]));
    }

    public function edit(MaintenanceTemplate $template): View
    {
        Gate::authorize('maintenance.manage');
        abort_if($template->isGlobal(), 403);

        return $this->form($template->load(['steps', 'categories', 'products']));
    }

    public function update(Request $request, MaintenanceTemplate $template): RedirectResponse
    {
        Gate::authorize('maintenance.manage');
        abort_if($template->isGlobal(), 403);
        $this->maintenance->saveTemplate($template, $request->validate($this->maintenance->rules(false, $request->user()->holding_id)), $request->user());

        return redirect()->route('mtemplates.index')->with('status', __('Saved: :name', ['name' => $template->label()]));
    }

    public function destroy(MaintenanceTemplate $template): RedirectResponse
    {
        Gate::authorize('maintenance.manage');
        abort_if($template->isGlobal(), 403);

        if (MaintenanceReport::where('maintenance_template_id', $template->id)->exists()) {
            return back()->with('error', __('This template already has reports. Switch it off instead of deleting.'));
        }

        // A deleted copy brings the global original back.
        if ($template->source) {
            $this->maintenance->setDisabled($template->source, request()->user()->holding, false);
        }
        $template->delete();

        return redirect()->route('mtemplates.index')->with('status', __('Deleted.'));
    }

    /** Who runs this test at each branch: own staff or a connected service center. */
    public function performers(Request $request, MaintenanceTemplate $template, MaintenancePerformers $performers): View
    {
        Gate::authorize('maintenance.manage');
        $holding = $request->user()->holding_id;

        return view('maintenance.templates.performers', [
            'template' => $template,
            'links' => $performers->links($holding),
            'rows' => Branch::visibleTo($request->user())->orderBy('name')->get()->map(fn (Branch $b) => [
                'branch' => $b,
                'candidates' => $performers->candidates($holding, $b->id),
                'link' => $performers->at($holding, $template->id, $b->id),
            ]),
        ]);
    }

    public function savePerformers(Request $request, MaintenanceTemplate $template, MaintenancePerformers $performers): RedirectResponse
    {
        Gate::authorize('maintenance.manage');
        $data = $request->validate(['performers' => ['array'], 'performers.*' => ['nullable', 'string']]);
        $performers->save($template, Branch::visibleTo($request->user())->get(), $data['performers'] ?? [], $request->user());

        return redirect()->route('mtemplates.index')->with('status', __('Saved: :name', ['name' => $template->label()]));
    }

    /** Copy a global template to change its steps or tolerances; the global one is switched off for the company. */
    public function clone(Request $request, MaintenanceTemplate $template): RedirectResponse
    {
        Gate::authorize('maintenance.manage');
        abort_unless($template->isGlobal(), 404);
        $copy = $this->maintenance->clone($template->load(['steps', 'categories']), $request->user());

        return redirect()->route('mtemplates.edit', $copy)->with('status', __('Copied. The global template is switched off for your company.'));
    }

    /** Switch a global template off or on for the company. */
    public function toggle(Request $request, MaintenanceTemplate $template): RedirectResponse
    {
        Gate::authorize('maintenance.manage');
        abort_unless($template->isGlobal(), 404);
        $off = ! $template->disabledBy()->where('holdings.id', $request->user()->holding_id)->exists();
        $this->maintenance->setDisabled($template, $request->user()->holding, $off);

        return back()->with('status', $off ? __('Switched off: :name', ['name' => $template->label()]) : __('Switched on: :name', ['name' => $template->label()]));
    }

    private function form(MaintenanceTemplate $template): View
    {
        return view('maintenance.templates.form', [
            'template' => $template,
            'global' => false,
            'action' => $template->exists ? route('mtemplates.update', $template) : route('mtemplates.store'),
            'back' => route('mtemplates.index'),
            'categories' => Category::whereNull('parent_id')->with(['children' => fn ($q) => $q->orderBy('ru')])->orderBy('ru')->get(),
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'tools' => TestTool::orderBy('ru')->get(),
        ]);
    }
}

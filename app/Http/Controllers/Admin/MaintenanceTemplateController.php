<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceTemplate;
use App\Models\TestTool;
use App\Services\MaintenanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Super admin: global maintenance templates offered to every company
 * (what to test on which equipment category, how often, with which tools).
 */
class MaintenanceTemplateController extends Controller
{
    public function __construct(private MaintenanceService $maintenance) {}

    public function index(): View
    {
        return view('admin.maintenance.index', [
            'templates' => MaintenanceTemplate::whereNull('holding_id')->with(['categories', 'steps'])->withCount('disabledBy')->orderBy('ru')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new MaintenanceTemplate(['is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $template = $this->maintenance->saveTemplate(new MaintenanceTemplate, $request->validate($this->maintenance->rules(true)), $request->user());

        return redirect()->route('admin.maintenance.index')->with('status', __('Saved: :name', ['name' => $template->label()]));
    }

    public function edit(MaintenanceTemplate $template): View
    {
        abort_unless($template->isGlobal(), 404);

        return $this->form($template->load(['steps', 'categories']));
    }

    public function update(Request $request, MaintenanceTemplate $template): RedirectResponse
    {
        abort_unless($template->isGlobal(), 404);
        $this->maintenance->saveTemplate($template, $request->validate($this->maintenance->rules(true)), $request->user());

        return redirect()->route('admin.maintenance.index')->with('status', __('Saved: :name', ['name' => $template->label()]));
    }

    public function destroy(MaintenanceTemplate $template): RedirectResponse
    {
        abort_unless($template->isGlobal(), 404);

        if (MaintenanceReport::withoutGlobalScope('tenant')->where('maintenance_template_id', $template->id)->exists()) {
            return back()->with('error', __('Companies already have reports for this template. Switch it off instead of deleting.'));
        }

        $template->delete();

        return redirect()->route('admin.maintenance.index')->with('status', __('Deleted.'));
    }

    private function form(MaintenanceTemplate $template): View
    {
        return view('maintenance.templates.form', [
            'template' => $template,
            'global' => true,
            'action' => $template->exists ? route('admin.maintenance.update', $template) : route('admin.maintenance.store'),
            'back' => route('admin.maintenance.index'),
            'categories' => Category::equipment()->whereNull('parent_id')->with(['children' => fn ($q) => $q->orderBy('ru')])->orderBy('ru')->get(),
            'products' => collect(),
            'tools' => TestTool::orderBy('ru')->get(),
        ]);
    }
}

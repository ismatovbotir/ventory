<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceResult;
use App\Models\TestTool;
use App\Models\ToolUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Test tools": the company's own instruments (weight sets, test cards…).
 * A tool kind that needs calibration (super admin directory) can be used in
 * a test only with a certificate valid on that day.
 */
class ToolUnitController extends Controller
{
    public function index(): View
    {
        return view('maintenance.tools', [
            'units' => ToolUnit::with('tool')->orderBy('valid_until')->get(),
            'tools' => TestTool::orderBy('ru')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('maintenance.manage');
        $tool = TestTool::findOrFail($request->integer('test_tool_id'));
        $needs = $tool->needsCertificate();

        $data = $request->validate([
            'test_tool_id' => ['required', 'integer'],
            'serial' => ['required', 'string', 'max:100', Rule::unique('tool_units')->where('holding_id', $request->user()->holding_id)->where('test_tool_id', $tool->id)],
            'certificate_number' => [$needs ? 'required' : 'nullable', 'string', 'max:100'],
            'valid_until' => [$needs ? 'required' : 'nullable', 'date'],
            'certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if ($needs && $tool->calibration_months && now()->addMonths($tool->calibration_months)->lt($data['valid_until'])) {
            return back()->withInput()->withErrors(['valid_until' => __('A certificate for this tool is valid for at most :n months.', ['n' => $tool->calibration_months])]);
        }

        $data['certificate'] = $request->file('certificate')?->store('tools/'.$request->user()->holding_id, 'public');
        ToolUnit::create($data);

        return back()->with('status', __('Saved.'));
    }

    public function destroy(ToolUnit $unit): RedirectResponse
    {
        Gate::authorize('maintenance.manage');

        if (MaintenanceResult::where('tool_unit_id', $unit->id)->exists()) {
            return back()->with('error', __('This instrument was used in reports and cannot be deleted.'));
        }

        if ($unit->certificate) {
            Storage::disk('public')->delete($unit->certificate);
        }
        $unit->delete();

        return back()->with('status', __('Deleted.'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Warehouse;
use App\Services\HandoverService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Employees": everyone who can be responsible for devices and areas, with their badges. Users are here
 * too (their name, phone and deactivation come from Users and roles). Nobody is deleted, only deactivated.
 */
class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'location' => ['nullable', 'string']]);

        return view('employees.index', [
            'employees' => Employee::with(['user.role', 'location', 'areas.branch'])->withCount(['assets'])
                ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('position', 'like', "%{$t}%")->orWhere('phone', 'like', "%{$t}%")))
                ->when($filters['location'] ?? null, fn ($q, $l) => $q->where('location_id', $l))
                ->orderByRaw('deactivated_at is not null')->orderBy('name')->paginate(50)->withQueryString(),
            'editing' => $request->query('edit') ? Employee::active()->findOrFail($request->query('edit')) : null,
            'warehouses' => Warehouse::orderByDesc('is_central')->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = Employee::create($this->validated($request));

        return redirect()->route('employees.index')->with('status', __('Employee added: :name', ['name' => $employee->name]));
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $employee->update($this->validated($request, $employee));

        return redirect()->route('employees.index')->with('status', __('Saved.'));
    }

    /** They can't be chosen and their badge stops working; devices keep their name until someone takes them over. */
    public function deactivate(Employee $employee): RedirectResponse
    {
        abort_if($employee->user_id !== null, 403); // a user is deactivated on Users and roles
        DB::transaction(function () use ($employee) {
            Area::where('employee_id', $employee->id)->update(['employee_id' => null]);
            $employee->update(['deactivated_at' => now()]);
        });

        return redirect()->route('employees.index')->with('status', __('Deactivated: :name', ['name' => $employee->name]));
    }

    public function activate(Employee $employee): RedirectResponse
    {
        abort_if($employee->user_id !== null, 403);
        $employee->update(['deactivated_at' => null]);

        return redirect()->route('employees.index')->with('status', __('Activated: :name', ['name' => $employee->name]));
    }

    /** Lost badge: a new code, the old badge stops working. */
    public function renewBadge(Employee $employee): RedirectResponse
    {
        $employee->update(['badge_code' => Employee::newBadgeCode()]);

        return back()->with('status', __('New badge code made. Print a new badge: the old one no longer works.'));
    }

    /** Printable badges of the ticked employees (credit card size). */
    public function badges(Request $request): View
    {
        $ids = $request->validate(['employees' => ['array', 'max:200'], 'employees.*' => ['string']])['employees'] ?? [];

        return view('employees.badges', [
            'employees' => Employee::active()->whereKey($ids)->with('location')->orderBy('name')->get(),
            'company' => $request->user()->holding->company,
        ]);
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        $holding = $request->user()->holding_id;
        $request->merge(['badge_code' => HandoverService::normalizeBadge((string) $request->input('badge_code')) ?: null]);
        $data = $request->validate([
            'name' => [$employee?->user_id ? 'nullable' : 'required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'location_id' => ['nullable', 'string', Rule::exists('locations', 'id')->where('holding_id', $holding)],
            // Printable ASCII, so it fits a Code 128 barcode; an existing company card can be scanned in.
            'badge_code' => ['nullable', 'string', 'min:6', 'max:40', 'regex:/^[\x21-\x7E]+$/', Rule::unique('employees')->where('holding_id', $holding)->ignore($employee?->id)],
        ], ['badge_code.unique' => __('Another employee has this badge code.')]);
        // Empty: keep the current code, or a new one is made for a new employee.
        if (blank($data['badge_code'] ?? null)) {
            unset($data['badge_code']);
        }

        return $employee?->user_id ? collect($data)->except(['name', 'phone'])->all() : $data;
    }
}

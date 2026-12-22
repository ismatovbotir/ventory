<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Handover;
use App\Models\Spot;
use App\Models\Warehouse;
use App\Support\PlaceCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Areas and spots inside a branch, managed on the location's page. */
class AreaController extends Controller
{
    public function store(Request $request, Branch $branch): RedirectResponse
    {
        $branch->areas()->create($this->validated($request, $branch) + ['holding_id' => $branch->holding_id]);

        return $this->back($branch->id)->with('status', __('Saved.'));
    }

    public function update(Request $request, Area $area): RedirectResponse
    {
        $area->update($this->validated($request, $area->branch, $area));

        return $this->back($area->branch_id)->with('status', __('Saved.'));
    }

    public function destroy(Area $area): RedirectResponse
    {
        $problem = match (true) {
            $area->is_main => __('The main area cannot be deleted.'),
            $area->spots()->exists() => __('Delete the spots of this area first.'),
            Asset::where('area_id', $area->id)->exists() || AssetMovement::where('to_area_id', $area->id)->exists()
                || Handover::where('area_id', $area->id)->exists() => __('This area has devices or history and cannot be deleted.'),
            default => null,
        };
        if ($problem) {
            return $this->back($area->branch_id)->with('error', $problem);
        }
        $area->delete();

        return $this->back($area->branch_id)->with('status', __('Deleted.'));
    }

    /** Add a spot (checkout lane, room, desk) to an area (default: the main one). */
    public function storeSpot(Request $request, Branch $branch): RedirectResponse
    {
        $data = $request->validateWithBag('spot', [
            'name' => ['required', 'string', 'max:100', Rule::unique('spots')->where('branch_id', $branch->id)],
            'area_id' => ['nullable', 'string', Rule::exists('areas', 'id')->where('branch_id', $branch->id)],
        ]);
        $branch->spots()->create(array_filter($data) + ['holding_id' => $branch->holding_id]);

        return $this->back($branch->id)->with('status', __('Saved.'));
    }

    /** Rename a spot. Its QR code holds the id, so printed codes keep working. */
    public function updateSpot(Request $request, Spot $spot): RedirectResponse
    {
        $spot->update($request->validateWithBag('spot', [
            'name' => ['required', 'string', 'max:100', Rule::unique('spots')->where('branch_id', $spot->branch_id)->ignore($spot->id)],
        ]));

        return $this->back($spot->branch_id)->with('status', __('Saved.'));
    }

    public function destroySpot(Spot $spot): RedirectResponse
    {
        if (Asset::where('spot_id', $spot->id)->exists() || AssetMovement::where('to_spot_id', $spot->id)->exists() || Handover::where('spot_id', $spot->id)->exists()) {
            return $this->back($spot->branch_id)->with('error', __('This spot has devices or history and cannot be deleted.'));
        }
        $spot->delete();

        return $this->back($spot->branch_id)->with('status', __('Deleted.'));
    }

    /** QR codes to print: every area and spot of the branch, or one (?place=a:<id> | s:<id>). */
    public function codes(Request $request, string $location): View
    {
        // A warehouse has only its own code; a branch its own, then its areas and spots.
        $branch = Branch::visibleTo($request->user())->with('areas.spots')->find($location) ?? Warehouse::visibleTo($request->user())->findOrFail($location);
        $only = $request->validate(['place' => ['nullable', 'string', 'max:30']])['place'] ?? null;
        $places = collect([[$branch, null]])->concat($branch->isWarehouse() ? [] : $branch->areas->flatMap(fn ($area) => [[$area, $area], ...$area->spots->map(fn ($spot) => [$spot, $area])]))
            ->when($only, fn ($all) => $all->filter(fn ($p) => $p[1] && PlaceCode::value($p[0]) === $only));
        abort_if($places->isEmpty(), 404);

        return view('locations.codes', ['branch' => $branch, 'places' => $places, 'single' => $only !== null, 'company' => $request->user()->holding->company]);
    }

    private function validated(Request $request, Branch $branch, ?Area $area = null): array
    {
        return $request->validateWithBag('area', [
            'name' => ['required', 'string', 'max:100', Rule::unique('areas')->where('branch_id', $branch->id)->ignore($area?->id)],
            'size' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'employee_id' => ['nullable', 'string', Rule::exists('employees', 'id')->where('holding_id', $branch->holding_id)->whereNull('deactivated_at')],
        ]);
    }

    private function back(string $branchId): RedirectResponse
    {
        return redirect()->route('locations.show', $branchId);
    }
}

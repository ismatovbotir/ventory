<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Holding;
use App\Models\Region;
use App\Support\Address;
use App\Support\Logo;
use App\Support\MapLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Company profile of the signed-in user's tenant. The owner fills it in
 * after sign-up; saving it sends the company to the super admin for review.
 */
class CompanyProfileController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return redirect()->route('admin.tenants.index');
        }

        $holding = $user->holding;

        return view('company.edit', [
            'holding' => $holding,
            'company' => $holding->company ?? new Company,
            'canEdit' => $user->isOwner(),
            // Regions grouped by country, with their cities (system directories).
            'regions' => Region::with(['country', 'cities' => fn ($q) => $q->orderBy('ru')])->orderBy('country_id')->orderBy('ru')->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'tax_id' => ['required', 'regex:/^\d{9}(\d{5})?$/'], // INN: 9 digits, or 14-digit PINFL
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[\d\s\-()]{7,}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'region_id' => ['required', 'integer', 'exists:regions,id'],
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where('region_id', $request->integer('region_id'))],
            'district' => ['nullable', 'string', 'max:150'],
            'brand' => ['nullable', 'string', 'max:255'],
            'map_url' => MapLink::rules(),
            'handover_badge' => ['sometimes', 'boolean'], // shown to approved retail chains
            'hidden' => ['sometimes', 'boolean'],
            'logo' => Logo::rules(),
            'remove_logo' => ['sometimes', 'boolean'],
        ], [
            'tax_id.regex' => __('INN must be 9 digits (or a 14-digit PINFL).'),
            'city_id.exists' => __('Choose a city in the selected region.'),
        ]);

        $holding = $user->holding;

        $company = $holding->company ?? new Company(['holding_id' => $holding->id, 'user_id' => $user->id]);
        $company->fill([
            'name' => $data['name'],
            'tax_id' => $data['tax_id'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'region_id' => $data['region_id'],
            'city_id' => $data['city_id'] ?? null,
            'district' => $data['district'] ?? null,
            'address' => Address::compose($data['region_id'], $data['city_id'] ?? null, $data['district'] ?? null),
            'brand' => $data['brand'] ?? null,
            ...MapLink::fields($data['map_url'] ?? null),
        ]);
        if ($request->hasFile('logo')) {
            $company->logo = Logo::store($request->file('logo'), $holding->id, $company->logo);
        } elseif ($request->boolean('remove_logo')) {
            Logo::delete($company->logo);
            $company->logo = null;
        }
        $company->save();

        $holding->name = $data['name'];
        $holding->hidden = $data['hidden'] ?? $holding->hidden;
        $holding->handover_badge = $data['handover_badge'] ?? $holding->handover_badge;

        // A new or rejected profile goes (back) to the super admin for review.
        if (in_array($holding->status, [Holding::DRAFT, Holding::REJECTED], true)) {
            $holding->status = Holding::PENDING;
        }

        $holding->save();

        return redirect()->route('company.edit')->with('status', $holding->isActive()
            ? __('Company profile saved.')
            : __('Profile sent for review. We will open the panel once it is approved.'));
    }
}

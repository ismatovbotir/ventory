<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\Area;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * "Users and roles": the owner and admins manage the company's users.
 * They can give any company role (never owner), link branch staff to their
 * branches, change roles and deactivate users (nobody is deleted). The owner
 * can't be changed or deactivated, and nobody can deactivate themself. Limited to the own company.
 */
class TeamController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::where('holding_id', $request->user()->holding_id)
            ->with(['role', 'branches', 'regions'])
            ->orderByRaw('deactivated_at is not null')->orderBy('name')
            ->get();

        return view('team.index', [
            'users' => $users,
            // Edit a member in the modal (?edit=); the owner and yourself can't be changed here.
            'editing' => ($e = $users->firstWhere('id', $request->query('edit'))) && ! $e->isOwner() && ! $e->is($request->user()) && ! $e->isDeactivated() ? $e : null,
            'roles' => Role::whereIn('key', Role::COMPANY_ROLES)->get()->sortBy(fn ($r) => array_search($r->key, Role::COMPANY_ROLES)),
            'branches' => Branch::orderBy('name')->get(),
            'employees' => Employee::active()->whereNull('user_id')->orderBy('name')->get(['id', 'name', 'position']),
            'regions' => Region::where('country_id', Region::whereIn('id', Branch::pluck('region_id'))->value('country_id') ?? Region::value('country_id'))->orderBy('ru')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->roleRules() + [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'locale' => ['nullable', Rule::in(SetLocale::LOCALES)],
            // Someone already on the Employees list who gets a login now.
            'employee_id' => ['nullable', 'string', Rule::exists('employees', 'id')->where('holding_id', $request->user()->holding_id)->whereNull('user_id')->whereNull('deactivated_at')],
        ]);

        DB::transaction(function () use ($data, $request) {
            $user = User::withoutEvents(fn () => User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'locale' => $data['locale'] ?? SetLocale::DEFAULT,
                'role_id' => Role::idFor($data['role']),
                'holding_id' => $request->user()->holding_id,
            ]));
            Employee::syncFrom($user, filled($data['employee_id'] ?? null) ? Employee::findOrFail($data['employee_id']) : null);

            $this->syncScope($user, $data);
        });

        return redirect()->route('users.index')->with('status', __('Team member added: :name', ['name' => $data['name']]));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeMember($request, $user);
        $data = $request->validate($this->roleRules() + ['locale' => ['nullable', Rule::in(SetLocale::LOCALES)]]);

        $user->update(['role_id' => Role::idFor($data['role'])] + array_filter(['locale' => $data['locale'] ?? null]));
        $this->syncScope($user, $data);

        return redirect()->route('users.index')->with('status', __('Role changed: :name', ['name' => $user->name]));
    }

    /**
     * Someone left: they are signed out everywhere and can't sign in or be chosen any more.
     * Users are never deleted, so documents and history keep their name.
     */
    public function deactivate(Request $request, User $user, TicketService $tickets): RedirectResponse
    {
        $this->authorizeMember($request, $user);

        DB::transaction(function () use ($user, $request, $tickets) {
            // Their warehouses go to the owner (a warehouse always has a responsible person); their branches,
            // areas and open tickets have nobody. Devices keep their name until someone takes them over.
            $owner = User::where('holding_id', $user->holding_id)->whereHas('role', fn ($q) => $q->where('key', Role::OWNER))->value('id');
            Warehouse::where('user_id', $user->id)->update(['user_id' => $owner]);
            Area::whereHas('responsible', fn ($q) => $q->where('user_id', $user->id))->update(['employee_id' => null]);
            $tickets->release($user, $request->user());

            $user->tokens()->delete();
            $user->forceFill(['deactivated_at' => now(), 'remember_token' => null])->save();
        });

        return redirect()->route('users.index')->with('status', __('Deactivated: :name', ['name' => $user->name]));
    }

    /** Back with the same role, branches and password. */
    public function activate(Request $request, User $user): RedirectResponse
    {
        $this->authorizeMember($request, $user);
        $user->forceFill(['deactivated_at' => null])->save();

        return redirect()->route('users.index')->with('status', __('Activated: :name', ['name' => $user->name]));
    }

    /** Role; branch staff need branches of the own company, regional managers need regions. */
    private function roleRules(): array
    {
        return [
            'role' => ['required', Rule::in(Role::COMPANY_ROLES)],
            'branches' => ['array', 'required_if:role,'.Role::BRANCH],
            'branches.*' => ['string', Rule::exists('locations', 'id')->where('type', 'branch')->where('holding_id', auth()->user()->holding_id)],
            'regions' => ['array', 'required_if:role,'.Role::REGIONAL],
            'regions.*' => ['integer', 'exists:regions,id'],
        ];
    }

    /** Branches for branch staff, regions for regional managers; nothing for other roles. */
    private function syncScope(User $user, array $data): void
    {
        $user->branches()->sync($data['role'] === Role::BRANCH ? $data['branches'] : []);
        $user->regions()->sync($data['role'] === Role::REGIONAL ? $data['regions'] : []);
    }

    /** Only users of the own company, never the owner, never yourself. */
    private function authorizeMember(Request $request, User $user): void
    {
        abort_unless($user->holding_id === $request->user()->holding_id, 404);
        abort_if($user->isOwner() || $user->is($request->user()), 403);
    }
}

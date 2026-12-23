<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Models\Holding;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Sign-up for retail chains, service centers and equipment sellers. A company
 * can be several of these at once (e.g. a seller that also repairs).
 * Creates a company (tenant) in "draft" status and its owner. The owner then
 * fills in the company profile and waits for the super admin's approval.
 */
class RegisterController extends Controller
{
    use RegistersUsers;

    /** After sign-up: the company profile page (see EnsureCompanyApproved). */
    protected $redirectTo = '/company';

    public function __construct()
    {
        $this->middleware('guest');
    }

    protected function validator(array $data)
    {
        return Validator::make($data, [
            'locale' => ['required', Rule::in(SetLocale::LOCALES)],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
    }

    protected function create(array $data)
    {
        return DB::transaction(function () use ($data) {
            $holding = Holding::create([
                'name' => $data['name'],
                'types' => array_keys(config('ventory.company_types')), // one kind of company: both sides
                'status' => Holding::DRAFT,
            ]);

            return User::create([
                'role_id' => Role::idFor(Role::OWNER),
                'holding_id' => $holding->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'locale' => $data['locale'],
            ]);
        });
    }
}

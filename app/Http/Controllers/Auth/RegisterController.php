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

    /** The signup form's "Company type" select: client (retail chain), seller (supplier) or both. */
    public const KINDS = ['retail' => ['retail'], 'supplier' => ['supplier'], 'both' => ['retail', 'supplier']];

    protected function validator(array $data)
    {
        return Validator::make($data, [
            'company_type' => ['required', 'string', Rule::in(array_keys(self::KINDS))],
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
                'types' => self::KINDS[$data['company_type']],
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

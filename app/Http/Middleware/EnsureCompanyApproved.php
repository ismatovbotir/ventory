<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until the super admin approves a company, its users can only open the
 * company profile page. The super admin always passes.
 */
class EnsureCompanyApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->hasActiveCompany()) {
            // The mobile app gets an error it can show; the web goes to the profile page.
            abort_if($request->expectsJson(), 403, __('Your company is waiting for approval.'));

            return redirect()->route('company.edit');
        }

        return $next($request);
    }
}

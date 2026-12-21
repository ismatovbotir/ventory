<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deactivated user is signed out at the next request, however they got in
 * (an open session, "remember me", a password reset). API tokens are deleted
 * when the user is deactivated.
 */
class EnsureUserActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isDeactivated()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort_if($request->expectsJson(), 401, __('Your account is deactivated. Contact your company administrator.'));

            return redirect()->route('login')->withErrors(['email' => __('Your account is deactivated. Contact your company administrator.')]);
        }

        return $next($request);
    }
}

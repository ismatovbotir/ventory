<?php

namespace App\Http\Middleware;

use App\Support\DevLogin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs every visitor in as a development user, only when APP_ENV=local
 * and DEV_AUTO_LOGIN is not false. Does nothing in any other environment.
 */
class DevAutoLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (DevLogin::enabled() && Auth::guest()) {
            Auth::login(DevLogin::userFor($request->session()->get('dev_persona')));
        }

        return $next($request);
    }
}

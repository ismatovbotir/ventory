<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pages for people of a company, approved or not; the super admin has no company. */
class EnsureCompanyUser
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->holding_id !== null, 403);

        return $next($request);
    }
}

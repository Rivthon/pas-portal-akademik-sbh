<?php

namespace App\Http\Middleware;

use App\Support\OperatorAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictOperatorAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user('web')?->hasRole(OperatorAccess::ROLE)) {
            abort_unless(
                $request->isMethodSafe() && in_array($request->route()?->getName(), OperatorAccess::READ_ROUTES, true),
                403,
                'Operator hanya memiliki akses lihat data akademik.'
            );
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Support\FieldworkRollout;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureFieldworkIsReleased
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(FieldworkRollout::enabled(), 404);

        return $next($request);
    }
}

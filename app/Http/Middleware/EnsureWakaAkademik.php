<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWakaAkademik
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->isMethodSafe() && (bool) $request->user('dosen')?->is_waka_akademik, 403);

        return $next($request);
    }
}

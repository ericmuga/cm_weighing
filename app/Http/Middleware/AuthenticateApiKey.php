<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Guards machine-to-machine endpoints (e.g. Business Central) with the shared BC_API_KEY. */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next)
    {
        $expected = (string) config('services.bc_api.key');
        $provided = (string) ($request->header('X-API-Key') ?: $request->bearerToken());

        if ($expected === '' || ! hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Archived users keep their tokens, so check the account on every request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->is_deleted === 'yes') {
            return response()->json(['message' => 'This account is archived.'], 403);
        }

        return $next($request);
    }
}

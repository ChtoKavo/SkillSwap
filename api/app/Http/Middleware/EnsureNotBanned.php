<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->is_banned) {
            $request->user()->currentAccessToken()?->delete();

            return response()->json([
                'message' => 'Ваш аккаунт заблокирован',
                'reason' => $user->banned_reason,
            ], 403);
        }

        return $next($request);
    }
}

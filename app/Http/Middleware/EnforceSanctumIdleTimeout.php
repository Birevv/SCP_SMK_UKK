<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnforceSanctumIdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $timeoutMinutes = (int) config('sanctum.idle_timeout', 60);

        if ($timeoutMinutes > 0) {
            $bearer = $request->bearerToken();
            $token = $bearer ? PersonalAccessToken::findToken($bearer) : null;

            if ($token instanceof PersonalAccessToken) {
                $isRemembered = in_array('remember', $token->abilities ?? [], true);
                if (! $isRemembered) {
                    $lastActive = $token->last_used_at ?? $token->created_at;

                    if ($lastActive && Carbon::parse($lastActive)->addMinutes($timeoutMinutes)->isPast()) {
                        $token->delete();

                        return response()->json([
                            'success' => false,
                            'message' => 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan login kembali.',
                            'session_expired' => true,
                        ], 401);
                    }
                }
            }
        }

        return $next($request);
    }
}

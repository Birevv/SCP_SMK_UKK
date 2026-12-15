<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceWebIdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && $request->hasSession()) {
            $webGuard = Auth::guard('web');
            $isRemembered = $webGuard->viaRemember()
                || (method_exists($webGuard, 'getRecallerName') && $request->cookies->has($webGuard->getRecallerName()));

            $timeoutMinutes = max(5, (int) env('WEB_IDLE_TIMEOUT', 60));
            $lastActivity = $request->session()->get('last_activity_at');
            $nowTimestamp = now()->timestamp;

            if (! $isRemembered && $lastActivity !== null && ($nowTimestamp - (int) $lastActivity) > ($timeoutMinutes * 60)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'session_expired' => true,
                        'message' => 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan login kembali.',
                    ], 401);
                }

                Notification::make()
                    ->warning()
                    ->title('Sesi Berakhir')
                    ->body('Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan login kembali.')
                    ->send();

                $loginUrl = Filament::getLoginUrl() ?? url('/app/login');

                return redirect()->to($loginUrl)->with(
                    'session_expired_notice',
                    'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan login kembali.'
                );
            }

            $request->session()->put('last_activity_at', $nowTimestamp);
        }

        return $next($request);
    }
}

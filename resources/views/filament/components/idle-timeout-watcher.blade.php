@auth
@php
    $idleMinutes = max(5, (int) env('WEB_IDLE_TIMEOUT', 60));
    $logoutUrl = \Filament\Facades\Filament::getLogoutUrl();
@endphp
<form id="scp-idle-logout-form" method="POST" action="{{ $logoutUrl }}" style="display: none;">
    @csrf
</form>
<script>
    (function () {
        if (window.__scpIdleWatcherInitialized) return;
        window.__scpIdleWatcherInitialized = true;

        var timeoutMs = {{ $idleMinutes }} * 60 * 1000;
        var idleTimer = null;

        function triggerAutoLogout() {
            var form = document.getElementById('scp-idle-logout-form');
            if (form) {
                form.submit();
            } else {
                window.location.href = @json(\Filament\Facades\Filament::getLoginUrl() ?? url('/app/login'));
            }
        }

        function resetIdleTimer() {
            if (idleTimer) clearTimeout(idleTimer);
            idleTimer = setTimeout(triggerAutoLogout, timeoutMs);
        }

        ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click'].forEach(function (evt) {
            window.addEventListener(evt, resetIdleTimer, { passive: true });
        });

        resetIdleTimer();
    })();
</script>
@endauth

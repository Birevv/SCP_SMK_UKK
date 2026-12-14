<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mobile Application (Flutter APK) Distribution
    |--------------------------------------------------------------------------
    |
    | When mobile_apk_url is empty or not an HTTPS URL, the landing page
    | renders the download buttons in a disabled "Segera hadir" state.
    | Set MOBILE_APK_URL to a valid https:// URL in .env to activate it.
    |
    */

    'mobile_apk_url' => env('MOBILE_APK_URL', 'https://github.com/Birevv/SCP_SMK_UKK/releases/download/v1.2.0/scp-mobile-v1.2.0.apk'),
    'mobile_apk_version' => env('MOBILE_APK_VERSION', '1.2.0'),
    'mobile_apk_released_at' => env('MOBILE_APK_RELEASED_AT', '14 Des 2026'),
    'mobile_apk_sha256' => env('MOBILE_APK_SHA256', '57ce183ff983cc63f2c8f4e6718931358e3b7f9553ef34f2127860d451841d41'),

];

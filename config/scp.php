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

    'mobile_apk_url' => env('MOBILE_APK_URL', 'https://github.com/Birevv/SCP_SMK_UKK/releases/download/v1.3.0/scp-mobile-v1.3.0.apk'),
    'mobile_apk_version' => env('MOBILE_APK_VERSION', '1.3.0'),
    'mobile_apk_released_at' => env('MOBILE_APK_RELEASED_AT', '17 Des 2026'),
    'mobile_apk_sha256' => env('MOBILE_APK_SHA256', '68e1aec92ed13188a3384d4b7436bd4afb0315905f5d208a162bd5f0b32635d1'),

];

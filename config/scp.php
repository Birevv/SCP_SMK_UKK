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
    'mobile_apk_sha256' => env('MOBILE_APK_SHA256', 'e511971bffbe9a1671e430bf6716240ed5d5fae333a3c1d645bf3daf2640c448'),

];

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

    'mobile_apk_url' => env('MOBILE_APK_URL', 'https://github.com/Birevv/SCP_SMK_UKK/releases/download/v1.1.0/scp-mobile-v1.1.0.apk'),
    'mobile_apk_version' => env('MOBILE_APK_VERSION', '1.1.0'),
    'mobile_apk_sha256' => env('MOBILE_APK_SHA256', '15b7f9fa2db6e4e9d252ebdda7e51c430de0d33009939c10e13ab1567f884b9f'),

];

<?php

return [
    /*
     * From your app at developers.tiktok.com. The app needs Login Kit and the
     * Content Posting API (Direct Post), with the scopes below, and this
     * redirect URI registered: {APP_URL}/accounts/tiktok/callback
     */
    'client_key' => env('TIKTOK_CLIENT_KEY'),
    'client_secret' => env('TIKTOK_CLIENT_SECRET'),

    'api_url' => env('TIKTOK_API_URL', 'https://open.tiktokapis.com/v2'),
    'authorize_url' => 'https://www.tiktok.com/v2/auth/authorize/',
    'scopes' => 'user.info.basic,video.publish',

    /* TikTok limits: photo title 90 characters, description 4,000, up to 35 photos. */
    'title_max_length' => 90,
    'description_max_length' => 4000,
];

<?php

return [
    'graph_url' => env('INSTAGRAM_GRAPH_URL', 'https://graph.facebook.com/v25.0'),

    /*
     * Needed only to exchange short-lived tokens for long-lived ones and to
     * refresh them. Posting works with any valid token without these.
     */
    'app_id' => env('FACEBOOK_APP_ID'),
    'app_secret' => env('FACEBOOK_APP_SECRET'),

    /*
     * Rendered post images are stored here. Instagram downloads each image
     * from its URL, so this disk must be publicly reachable from the
     * internet (APP_URL on a public domain, or an S3 bucket).
     */
    'image_disk' => env('INSTAGRAM_IMAGE_DISK', 'public'),

    /*
     * Headless Chrome/Chromium draws the post images from the HTML layouts.
     * Leave empty to find google-chrome / chromium on the PATH.
     */
    'chrome_path' => env('CHROME_PATH'),

    /* Instagram's limit is about 100 API-published posts per account per 24 hours. */
    'daily_limit' => (int) env('INSTAGRAM_DAILY_LIMIT', 50),

    'caption_max_length' => 2200,
    'max_hashtags' => 30,
];

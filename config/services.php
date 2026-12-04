<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'embedding_model' => env('OPENAI_EMBEDDING_MODEL', 'text-embedding-3-small'),
        // Put source photos on the cover slide? Off by default: a publisher's
        // photo on the cover is the easiest duplicate for Instagram to detect.
        'cover_photo' => (bool) env('AI_COVER_PHOTO', false),
    ],

    // Story grouping (rules with "group_stories").
    'stories' => [
        // Two articles are the same story when the cosine similarity of their
        // embeddings is at least this. Raise it if unrelated news gets merged.
        'threshold' => (float) env('STORY_MATCH_THRESHOLD', 0.6),
        // Only articles from the last N hours are compared.
        'window_hours' => (int) env('STORY_WINDOW_HOURS', 18),
        // How long a story waits for more sources before its post is made.
        'hold_minutes' => (int) env('STORY_HOLD_MINUTES', 45),
        // Most sources given to the AI for one post.
        'max_sources' => (int) env('STORY_MAX_SOURCES', 5),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'url' => env('GEMINI_URL', 'https://generativelanguage.googleapis.com/v1beta/'),
        'text_model' => env('GEMINI_MODEL', 'gemini-flash-latest'),
        'fallback_model' => env('GEMINI_FALLBACK_MODEL', 'gemini-2.5-flash-lite'),
        'tts_model' => env('GEMINI_TTS_MODEL', 'gemini-3.8-flash-lite-tts'),
        'image_model' => env('GEMINI_IMAGE_MODEL', 'gemini-3.1-flash-image'),
    ],

    // X (Twitter) API, OAuth 2.0. Create an app at console.x.com.
    'x' => [
        'client_id' => env('X_CLIENT_ID'),
        'client_secret' => env('X_CLIENT_SECRET'),
    ],

];

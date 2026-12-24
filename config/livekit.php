<?php

/*
 * Built-in video meetings (LiveKit). The secret signs every pass and must never reach a browser or Git.
 * Video stays switched off until url, api_url, key and secret are all set.
 */
return [
    // What browsers connect to (wss://...).
    'url' => env('LIVEKIT_URL'),
    // What this server calls for room actions (https://...). Defaults to url with http(s).
    'api_url' => env('LIVEKIT_API_URL'),
    'key' => env('LIVEKIT_KEY'),
    'secret' => env('LIVEKIT_SECRET'),
    // Room names: prefix + random part, so they never clash with another app on a shared server.
    'room_prefix' => env('LIVEKIT_ROOM_PREFIX', 'cal'),
    // Accept LiveKit webhooks. Leave off on a shared server: its events are not ours to check.
    'webhooks' => (bool) env('LIVEKIT_WEBHOOKS', false),
    // Who may join, and when (minutes).
    'early_minutes' => 10,
    'late_minutes' => 30,
];

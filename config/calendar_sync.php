<?php

// Two-way sync with the host's own calendar. Each provider is switched off until its OAuth app is configured.
// Redirect URIs to register with the provider: {APP_URL}/calendar/connect/google/callback
// and {APP_URL}/calendar/connect/microsoft/callback.
return [
    'google' => [
        'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
    ],
    'microsoft' => [
        'client_id' => env('MICROSOFT_CALENDAR_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CALENDAR_CLIENT_SECRET'),
        // "common" lets both work/school and personal Microsoft accounts connect.
        'tenant' => env('MICROSOFT_CALENDAR_TENANT', 'common'),
    ],
    // How far ahead busy times are read, in days. Matches the longest booking window.
    'days_ahead' => (int) env('CALENDAR_SYNC_DAYS_AHEAD', 365),
];

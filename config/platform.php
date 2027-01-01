<?php

declare(strict_types=1);

return [
    // Times are shown in the zone of each site; this one is used where there is no site, and for sites that chose none.
    'timezone' => env('PLATFORM_TIMEZONE', 'Asia/Kolkata'),

    // The platform owner's screens open only with two-step sign-in. Switch it off here only while nobody can sign in.
    'two_step_required' => (bool) env('TWO_STEP_REQUIRED', env('APP_ENV') === 'production'),

    // The addresses (IP) of this server, comma separated, for customers who bring their own domain. Empty: those of PLATFORM_DOMAIN.
    'server_ips' => env('SITE_SERVER_IPS', ''),

    // Where the server's backup writes down how it went (deploy/hosterdaddy/backup.sh).
    'backup_notes' => env('BACKUP_NOTES', '/var/lib/studio-backup'),

    // Product name shown in the platform chrome, e-mails and the "Made with" credit on sites.
    'name' => env('PLATFORM_NAME', 'Studio'),

    // "The people behind it" on the About page. Shown once a name and an email address are filled in.
    'company' => [
        'name' => env('PLATFORM_COMPANY'),
        'city' => env('PLATFORM_COMPANY_CITY'),
        'story' => env('PLATFORM_COMPANY_STORY'),
        'email' => env('PLATFORM_COMPANY_EMAIL'),
    ],

    // Google Fonts used by the platform (public site, sign-in, admin). Storefront templates
    // declare their own fonts in App\Site\TemplateRegistry.
    'fonts_url' => 'https://fonts.googleapis.com/css2?family=Libre+Franklin:wght@400;500;600;700&family=Source+Serif+4:ital,opsz,wght@0,8..60,400;0,8..60,600;1,8..60,400&family=Instrument+Sans:wght@400;500;600;700&display=swap',
];

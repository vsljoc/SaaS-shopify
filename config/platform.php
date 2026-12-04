<?php

declare(strict_types=1);

return [
    // Product name shown in the platform chrome, e-mails and the "Made with" credit on sites.
    'name' => env('PLATFORM_NAME', 'Studio'),

    // Google Fonts used by the platform (public site, sign-in, admin). Storefront templates
    // declare their own fonts in App\Site\TemplateRegistry.
    'fonts_url' => 'https://fonts.googleapis.com/css2?family=Libre+Franklin:wght@400;500;600;700&family=Source+Serif+4:ital,opsz,wght@0,8..60,400;0,8..60,600;1,8..60,400&family=Instrument+Sans:wght@400;500;600;700&display=swap',
];

<?php

return [
    /*
     * New sites start with their template's sample products (stores) or projects (websites), so they
     * look like the template preview (App\Site\StarterContent). The test suite turns it off by default
     * (phpunit.xml) because most tests expect an empty catalogue.
     */
    'samples' => (bool) env('STARTER_SAMPLES', true),
];

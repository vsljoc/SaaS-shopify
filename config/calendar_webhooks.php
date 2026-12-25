<?php

return [
    // Only for trying webhooks on your own computer: lets http:// and private addresses through in the
    // local and testing environments. Production always refuses them.
    'allow_private' => (bool) env('CALENDAR_WEBHOOKS_ALLOW_PRIVATE', false),
];

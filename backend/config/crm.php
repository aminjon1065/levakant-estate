<?php

return [
    'project' => env('CRM_PROJECT', 'retan-plaza'),

    // Доверенные прокси: IP/CIDR через запятую или *; пусто — не доверять никому.
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

    'site_url' => env('SITE_URL', 'http://localhost:4321'),

    'site_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SITE_ORIGINS', 'http://localhost:4321'))
    ))),
];

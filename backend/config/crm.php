<?php

return [
    'project' => env('CRM_PROJECT', 'retan-plaza'),

    'site_url' => env('SITE_URL', 'http://localhost:4321'),

    'site_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SITE_ORIGINS', 'http://localhost:4321'))
    ))),
];

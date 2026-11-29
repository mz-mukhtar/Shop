<?php

return [
    'pages' => [
        'ensure_pages_exist' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
        'paths' => [resource_path('js/Pages')],
        'extensions' => ['jsx'],
    ],
];

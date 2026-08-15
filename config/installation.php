<?php

return [
    'installed' => filter_var(
        env('POMOBO_INSTALLED', is_file(base_path('.env'))),
        FILTER_VALIDATE_BOOL,
    ),
    'directory' => env('POMOBO_INSTALLATION_CONFIG_DIR', storage_path('app/pomobo')),
    'browser_managed' => ! is_file(base_path('.env')),
];

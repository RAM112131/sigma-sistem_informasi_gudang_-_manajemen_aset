<?php

return [
    'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
    'restore' => [
        'pg_restore_binary' => env('SUPER_ADMIN_PG_RESTORE_BINARY', 'pg_restore'),
        'psql_binary' => env('SUPER_ADMIN_PSQL_BINARY', 'psql'),
        'timeout_seconds' => (int) env('SUPER_ADMIN_RESTORE_TIMEOUT_SECONDS', 3600),
        'max_upload_kilobytes' => (int) env('SUPER_ADMIN_RESTORE_MAX_UPLOAD_KB', 1048576),
    ],
];

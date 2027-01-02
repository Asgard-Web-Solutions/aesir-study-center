<?php

return [

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => false, // disable to preserve original behavior for existing applications
    ],

    'connections' => [

        // Read-only source for data imports (PRD #390 / #397): the old MySQL 8.0
        // database restored into a scratch instance. Configured from SOURCE_DB_*.
        'mysql_source' => [
            'driver' => 'mysql',
            'host' => env('SOURCE_DB_HOST', '127.0.0.1'),
            'port' => env('SOURCE_DB_PORT', '3306'),
            'database' => env('SOURCE_DB_DATABASE', 'source'),
            'username' => env('SOURCE_DB_USERNAME', 'root'),
            'password' => env('SOURCE_DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

    ],

];

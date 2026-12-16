<?php
declare(strict_types=1);

return [
    'app' => [
        'name' => 'jeX by DjDevs.eu', 'production' => false, 'base_url' => 'http://localhost:3000',
        'timezone' => 'Europe/Prague', 'locale' => 'cs_CZ', 'currency' => 'CZK',
        'key' => '', // Generate with php bin/console.php config:init
    ],
    'database' => [
        'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306,
        'database' => 'jex', 'username' => 'jex_app', 'password' => '', 'charset' => 'utf8mb4',
        'sqlite_path' => __DIR__ . '/storage/development.sqlite',
    ],
    'files' => ['base_url' => '', 'token' => ''],
    'owner' => ['username' => 'admin', 'email' => 'owner@example.com', 'full_name' => 'Správce aplikace'],
    'session' => ['name' => 'jex_session', 'lifetime' => 43200, 'secure' => false],
];

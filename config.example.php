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
    'owner' => ['username' => 'admin', 'email' => 'owner@example.com', 'full_name' => 'Správce aplikace'],
    'session' => ['name' => 'jex_session', 'lifetime' => 43200, 'secure' => false],
    'smtp' => [
        'enabled' => false, 'host' => 'smtp.example.com', 'port' => 465, 'username' => '',
        'password' => '', 'encryption' => 'ssl', 'auth' => true, 'from_email' => 'jex@example.com',
        'from_name' => 'jeX', 'reply_to' => 'jex@example.com', 'timeout' => 30,
    ],
    'wirepusher' => ['enabled' => false, 'endpoint' => 'https://wirepusher.com/send', 'id' => '', 'type' => 'jex', 'timeout' => 15, 'ca_file' => null],
    'queue' => ['max_attempts' => 5, 'batch_size' => 20, 'max_runtime' => 50, 'retry_delays' => [60,300,900,3600,21600], 'lease_seconds' => 120, 'retention_days' => 30],
    'billing' => [
        'currency' => 'CZK', 'due_days' => 14, 'number_format' => '{year}{number:04}',
        'supplier' => ['name' => '', 'street' => '', 'city' => '', 'postal_code' => '', 'country' => 'CZ', 'company_id' => '', 'vat_id' => ''],
        'bank_account' => '', 'iban' => '', 'bic' => '', 'vat_payer' => false,
        'note' => '', 'pdf_directory' => __DIR__ . '/storage/invoices',
        'auto_issue_enabled' => false,
    ],
];

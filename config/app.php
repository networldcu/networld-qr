<?php
return [
    'name' => $_ENV['APP_NAME'] ?? 'NETWORLD QR Personal',
    'version' => '1.0.0-beta.3',
    'env' => $_ENV['APP_ENV'] ?? 'production',
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOL),
    'url' => rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL')), '/'),
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'UTC',
    'mail_from_address' => $_ENV['MAIL_FROM_ADDRESS'] ?? '',
    'mail_from_name' => $_ENV['MAIL_FROM_NAME'] ?? 'NETWORLD QR Personal',
];

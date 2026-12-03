<?php
declare(strict_types=1);

return [
    'name' => $_ENV['APP_NAME'] ?? 'PeopleDesk',
    'url' => rtrim($_ENV['APP_URL'] ?? '', '/'),
    'env' => $_ENV['APP_ENV'] ?? 'production',
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOL),
    'timezone' => 'Asia/Ho_Chi_Minh',
    'session_name' => $_ENV['SESSION_NAME'] ?? 'peopledesk_session',
    'page_size' => 15,
];

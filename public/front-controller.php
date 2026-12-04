<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/Controllers/bootstrap.php';

try {
    $router = require dirname(__DIR__) . '/routes/web.php';
    $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
} catch (Throwable $exception) {
    error_log($exception->__toString());
    http_response_code(500);
    if (app_config('debug')) {
        echo '<pre>' . e($exception->__toString()) . '</pre>';
    } else {
        view('errors/500', ['title' => 'Lỗi hệ thống']);
    }
}

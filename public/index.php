<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($method === 'GET' && $path === '/health') {
    jsonResponse(200, [
        'status' => 'ok',
        'service' => 'client-portal',
        'env' => env('APP_ENV', 'dev'),
    ]);
    exit;
}

if ($method === 'POST' && $path === '/api/client/auth/login') {
    jsonResponse(501, [
        'message' => 'Not implemented yet',
        'next' => 'Sprint 1: client auth and session',
    ]);
    exit;
}

if ($method === 'GET' && $path === '/api/client/servers') {
    jsonResponse(501, [
        'message' => 'Not implemented yet',
        'next' => 'Sprint 1: servers list filtered by client tags',
    ]);
    exit;
}

jsonResponse(404, [
    'message' => 'Not Found',
    'path' => $path,
]);


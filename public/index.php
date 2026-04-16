<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/servers.php';
require_once __DIR__ . '/../src/views.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($method === 'GET' && $path === '/') {
    if (currentClient() !== null) {
        redirectTo('/servers');
    }
    redirectTo('/login');
    exit;
}

if ($method === 'GET' && $path === '/login') {
    renderLoginPage();
    exit;
}

if ($method === 'POST' && $path === '/login') {
    handleLoginPageSubmit();
    exit;
}

if ($method === 'POST' && $path === '/logout') {
    handleLogoutPageSubmit();
    exit;
}

if ($method === 'GET' && $path === '/servers') {
    renderServersPage();
    exit;
}

if ($method === 'GET' && preg_match('#^/servers/(\d+)$#', $path, $matches) === 1) {
    renderServerDetailsPage((int) $matches[1]);
    exit;
}

if ($method === 'GET' && $path === '/health') {
    jsonResponse(200, [
        'status' => 'ok',
        'service' => 'client-portal',
        'env' => env('APP_ENV', 'dev'),
    ]);
    exit;
}

if ($method === 'POST' && $path === '/api/client/auth/login') {
    handleLogin();
    exit;
}

if ($method === 'POST' && $path === '/api/client/auth/logout') {
    handleLogout();
    exit;
}

if ($method === 'GET' && $path === '/api/client/me') {
    handleMe();
    exit;
}

if ($method === 'GET' && $path === '/api/client/servers') {
    handleServersList();
    exit;
}

if ($method === 'GET' && preg_match('#^/api/client/servers/(\d+)$#', $path, $matches) === 1) {
    handleServerDetails((int) $matches[1]);
    exit;
}

jsonResponse(404, [
    'message' => 'Not Found',
    'path' => $path,
]);


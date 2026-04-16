<?php

declare(strict_types=1);

function portalDb(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        env('PORTAL_DB_HOST', '127.0.0.1'),
        env('PORTAL_DB_PORT', '3306'),
        env('PORTAL_DB_NAME', 'client_portal')
    );

    $pdo = new PDO($dsn, env('PORTAL_DB_USER', 'portal_user'), env('PORTAL_DB_PASS', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    return $pdo;
}

function rackTablesDb(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        env('RT_DB_HOST', '127.0.0.1'),
        env('RT_DB_PORT', '3306'),
        env('RT_DB_NAME', 'racktables')
    );

    $pdo = new PDO($dsn, env('RT_DB_USER', 'rt_readonly'), env('RT_DB_PASS', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    return $pdo;
}

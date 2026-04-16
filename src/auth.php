<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function findClientByLogin(string $login): ?array
{
    $statement = portalDb()->prepare(
        'SELECT id, name, login, password_hash, status, locale, failed_attempts, locked_until
         FROM client_account
         WHERE login = :login
         LIMIT 1'
    );
    $statement->execute(['login' => $login]);
    $client = $statement->fetch();

    return is_array($client) ? $client : null;
}

function findClientById(int $clientId): ?array
{
    $statement = portalDb()->prepare(
        'SELECT id, name, login, status, locale
         FROM client_account
         WHERE id = :id
         LIMIT 1'
    );
    $statement->execute(['id' => $clientId]);
    $client = $statement->fetch();

    return is_array($client) ? $client : null;
}

function logClientAuth(?int $clientId, string $login, string $action, ?string $details = null): void
{
    $statement = portalDb()->prepare(
        'INSERT INTO client_auth_log (client_id, login, action, ip_address, user_agent, details)
         VALUES (:client_id, :login, :action, :ip_address, :user_agent, :details)'
    );
    $statement->execute([
        'client_id' => $clientId,
        'login' => $login,
        'action' => $action,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        'details' => $details,
    ]);
}

function registerFailedLogin(?array $client, string $login, string $reason): void
{
    $clientId = $client['id'] ?? null;

    if ($client !== null && isset($client['id'])) {
        $failedAttempts = (int) $client['failed_attempts'] + 1;
        $maxAttempts = (int) env('AUTH_MAX_FAILED_ATTEMPTS', '5');
        $lockMinutes = (int) env('AUTH_LOCK_MINUTES', '15');
        $lockedUntil = $failedAttempts >= $maxAttempts
            ? nowUtc()->modify(sprintf('+%d minutes', $lockMinutes))->format('Y-m-d H:i:s')
            : null;

        $statement = portalDb()->prepare(
            'UPDATE client_account
             SET failed_attempts = :failed_attempts,
                 locked_until = :locked_until
             WHERE id = :id'
        );
        $statement->execute([
            'failed_attempts' => $failedAttempts,
            'locked_until' => $lockedUntil,
            'id' => (int) $client['id'],
        ]);
    }

    logClientAuth($clientId, $login, 'login_failed', $reason);
}

function resetFailedLoginState(int $clientId): void
{
    $statement = portalDb()->prepare(
        'UPDATE client_account
         SET failed_attempts = 0,
             locked_until = NULL
         WHERE id = :id'
    );
    $statement->execute(['id' => $clientId]);
}

function currentClient(): ?array
{
    startClientSession();

    $clientId = $_SESSION['client_id'] ?? null;
    if (!is_int($clientId) && !ctype_digit((string) $clientId)) {
        return null;
    }

    return findClientById((int) $clientId);
}

function requireClient(): array
{
    $client = currentClient();
    if ($client === null) {
        jsonResponse(401, ['message' => 'Authentication required']);
        exit;
    }

    return $client;
}

function handleLogin(): void
{
    startClientSession();
    $payload = requestJson();
    $login = trim((string) ($payload['login'] ?? ''));
    $password = (string) ($payload['password'] ?? '');

    if ($login === '' || $password === '') {
        jsonResponse(422, ['message' => 'Login and password are required']);
        return;
    }

    $client = findClientByLogin($login);
    if ($client === null) {
        logClientAuth(null, $login, 'login_failed', 'Unknown login');
        jsonResponse(401, ['message' => 'Invalid credentials']);
        return;
    }

    if ($client['status'] !== 'active') {
        logClientAuth((int) $client['id'], $login, 'login_failed', 'Blocked account');
        jsonResponse(403, ['message' => 'Account is blocked']);
        return;
    }

    $lockedUntil = $client['locked_until'] ?? null;
    if ($lockedUntil !== null && $lockedUntil !== '' && strtotime($lockedUntil) > time()) {
        logClientAuth((int) $client['id'], $login, 'login_failed', 'Account temporarily locked');
        jsonResponse(423, ['message' => 'Account is temporarily locked']);
        return;
    }

    if (!password_verify($password, (string) $client['password_hash'])) {
        registerFailedLogin($client, $login, 'Invalid password');
        jsonResponse(401, ['message' => 'Invalid credentials']);
        return;
    }

    resetFailedLoginState((int) $client['id']);
    session_regenerate_id(true);
    $_SESSION['client_id'] = (int) $client['id'];
    $_SESSION['login_at'] = time();
    logClientAuth((int) $client['id'], $login, 'login_success');

    jsonResponse(200, [
        'client' => [
            'id' => (int) $client['id'],
            'name' => $client['name'],
            'login' => $client['login'],
            'locale' => $client['locale'],
        ],
    ]);
}

function handleLogout(): void
{
    startClientSession();
    $client = currentClient();

    if ($client !== null) {
        logClientAuth((int) $client['id'], $client['login'], 'logout');
    }

    $_SESSION = [];
    if (session_id() !== '') {
        session_destroy();
    }

    jsonResponse(200, ['message' => 'Logged out']);
}

function handleMe(): void
{
    $client = requireClient();

    jsonResponse(200, [
        'client' => [
            'id' => (int) $client['id'],
            'name' => $client['name'],
            'login' => $client['login'],
            'locale' => $client['locale'],
            'status' => $client['status'],
        ],
    ]);
}

<?php

declare(strict_types=1);

require_once __DIR__ . '/servers.php';

function escapeHtml(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function renderPage(string $title, string $content, ?array $client = null): void
{
    header('Content-Type: text/html; charset=utf-8');
    $clientName = $client !== null ? escapeHtml((string) $client['name']) : '';
    $nav = $client !== null
        ? <<<HTML
        <div class="nav">
          <div class="nav-links">
            <a href="/servers">Servers</a>
          </div>
          <div class="nav-user">
            <span>{$clientName}</span>
            <form method="post" action="/logout">
              <button type="submit">Logout</button>
            </form>
          </div>
        </div>
        HTML
        : '';

    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$title}</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f5f7fb; color: #1f2937; margin: 0; }
    .shell { max-width: 1100px; margin: 0 auto; padding: 32px 20px 48px; }
    .card { background: #fff; border: 1px solid #dbe1ea; border-radius: 12px; padding: 24px; box-shadow: 0 6px 24px rgba(15, 23, 42, 0.05); }
    h1 { margin: 0 0 16px; font-size: 28px; }
    h2 { margin: 0 0 12px; font-size: 20px; }
    p { margin: 0 0 12px; color: #4b5563; }
    .nav { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; }
    .nav-links a, .link { color: #2563eb; text-decoration: none; }
    .nav-user { display: flex; align-items: center; gap: 12px; }
    form.inline { display: inline; }
    input, button { font: inherit; }
    input[type="text"], input[type="password"], select {
      width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; box-sizing: border-box;
    }
    button {
      padding: 10px 14px; border: 0; border-radius: 8px; background: #2563eb; color: #fff; cursor: pointer;
    }
    button.secondary { background: #64748b; }
    .grid { display: grid; gap: 16px; }
    .grid.two { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; }
    .ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #047857; padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; margin-top: 16px; }
    th, td { text-align: left; padding: 12px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
    th { color: #475569; font-weight: 600; }
    .tags { display: flex; flex-wrap: wrap; gap: 6px; }
    .tag { background: #eff6ff; color: #1d4ed8; padding: 4px 8px; border-radius: 999px; font-size: 12px; }
    .meta { display: grid; grid-template-columns: 200px 1fr; gap: 10px 16px; }
    @media (max-width: 760px) {
      .grid.two, .meta { grid-template-columns: 1fr; }
      .nav { flex-direction: column; align-items: flex-start; gap: 12px; }
      table, thead, tbody, tr, th, td { display: block; }
      thead { display: none; }
      td { padding: 10px 0; }
    }
  </style>
</head>
<body>
  <div class="shell">
    {$nav}
    {$content}
  </div>
</body>
</html>
HTML;
}

function redirectTo(string $location): void
{
    header('Location: ' . $location, true, 302);
}

function renderLoginPage(?string $error = null): void
{
    if (currentClient() !== null) {
        redirectTo('/servers');
        return;
    }

    $errorHtml = $error !== null ? '<div class="error">' . escapeHtml($error) . '</div>' : '';
    $content = <<<HTML
    <div class="card" style="max-width: 420px; margin: 72px auto 0;">
      <h1>Client Portal</h1>
      <p>Sign in to access your infrastructure.</p>
      {$errorHtml}
      <form method="post" action="/login" class="grid">
        <label>
          <span>Login</span>
          <input type="text" name="login" autocomplete="username" required>
        </label>
        <label>
          <span>Password</span>
          <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button type="submit">Sign in</button>
      </form>
    </div>
    HTML;

    renderPage('Login', $content);
}

function handleLoginPageSubmit(): void
{
    startClientSession();
    $login = trim((string) ($_POST['login'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($login === '' || $password === '') {
        renderLoginPage('Login and password are required.');
        return;
    }

    $client = findClientByLogin($login);
    if ($client === null || !password_verify($password, (string) $client['password_hash'])) {
        if ($client !== null) {
            registerFailedLogin($client, $login, 'Invalid password');
        } else {
            logClientAuth(null, $login, 'login_failed', 'Unknown login');
        }
        renderLoginPage('Invalid credentials.');
        return;
    }

    if ($client['status'] !== 'active') {
        logClientAuth((int) $client['id'], $login, 'login_failed', 'Blocked account');
        renderLoginPage('Account is blocked.');
        return;
    }

    $lockedUntil = $client['locked_until'] ?? null;
    if ($lockedUntil !== null && $lockedUntil !== '' && strtotime($lockedUntil) > time()) {
        logClientAuth((int) $client['id'], $login, 'login_failed', 'Account temporarily locked');
        renderLoginPage('Account is temporarily locked.');
        return;
    }

    resetFailedLoginState((int) $client['id']);
    session_regenerate_id(true);
    $_SESSION['client_id'] = (int) $client['id'];
    $_SESSION['login_at'] = time();
    logClientAuth((int) $client['id'], $login, 'login_success');
    redirectTo('/servers');
}

function handleLogoutPageSubmit(): void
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

    redirectTo('/login');
}

function renderServersPage(): void
{
    $client = requireClientPage();
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 20)));
    $search = trim((string) ($_GET['search'] ?? ''));
    $tagId = isset($_GET['tag']) && $_GET['tag'] !== '' ? (int) $_GET['tag'] : null;
    $result = fetchClientServers((int) $client['id'], $search, $tagId, $page, $limit);

    $rows = '';
    foreach ($result['items'] as $server) {
        $tags = $server['tags'] === []
            ? '<span>-</span>'
            : '<div class="tags">' . implode('', array_map(
                static fn (string $tag): string => '<span class="tag">' . escapeHtml($tag) . '</span>',
                $server['tags']
            )) . '</div>';

        $rows .= sprintf(
            '<tr><td><a class="link" href="/servers/%d">%s</a></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
            $server['id'],
            escapeHtml($server['name']),
            escapeHtml($server['primary_ip'] ?? '-'),
            escapeHtml($server['rack_name'] ?? '-'),
            $server['has_problems'] ? 'Problem' : 'OK',
            $tags
        );
    }

    if ($rows === '') {
        $rows = '<tr><td colspan="5">No servers found for the selected filters.</td></tr>';
    }

    $content = sprintf(
        <<<HTML
        <div class="card">
          <h1>Servers</h1>
          <p>Visible inventory is filtered by RackTables tags assigned to the current client.</p>
          <form method="get" action="/servers" class="grid two">
            <label>
              <span>Search</span>
              <input type="text" name="search" value="%s" placeholder="hostname or IP">
            </label>
            <label>
              <span>Tag ID filter</span>
              <input type="text" name="tag" value="%s" placeholder="optional RackTables tag id">
            </label>
            <div>
              <button type="submit">Apply filters</button>
            </div>
          </form>
          <table>
            <thead>
              <tr>
                <th>Name</th>
                <th>Primary IP</th>
                <th>Rack</th>
                <th>Status</th>
                <th>Tags</th>
              </tr>
            </thead>
            <tbody>%s</tbody>
          </table>
          <p>Total: %d</p>
        </div>
        HTML,
        escapeHtml($search),
        escapeHtml($tagId !== null ? (string) $tagId : ''),
        $rows,
        $result['total']
    );

    renderPage('Servers', $content, $client);
}

function renderServerDetailsPage(int $serverId): void
{
    $client = requireClientPage();
    $server = fetchClientServerById((int) $client['id'], $serverId);

    if ($server === null) {
        http_response_code(403);
        renderPage('Access denied', '<div class="card"><h1>Access denied</h1><p>This server does not belong to the current client.</p></div>', $client);
        return;
    }

    $tags = $server['tags'] === []
        ? '<span>-</span>'
        : '<div class="tags">' . implode('', array_map(
            static fn (string $tag): string => '<span class="tag">' . escapeHtml($tag) . '</span>',
            $server['tags']
        )) . '</div>';

    $comment = trim((string) ($server['comment'] ?? ''));
    $commentHtml = $comment === '' ? '-' : nl2br(escapeHtml($comment));

    $content = sprintf(
        <<<HTML
        <div class="card">
          <p><a class="link" href="/servers">&larr; Back to servers</a></p>
          <h1>%s</h1>
          <div class="meta">
            <strong>Primary IP</strong><span>%s</span>
            <strong>Rack</strong><span>%s</span>
            <strong>Asset No</strong><span>%s</span>
            <strong>Object Type</strong><span>%d</span>
            <strong>Status</strong><span>%s</span>
            <strong>Tags</strong><span>%s</span>
            <strong>Comment</strong><span>%s</span>
          </div>
        </div>
        HTML,
        escapeHtml($server['name']),
        escapeHtml($server['primary_ip'] ?? '-'),
        escapeHtml($server['rack_name'] ?? '-'),
        escapeHtml($server['asset_no'] ?? '-'),
        $server['objtype_id'],
        $server['has_problems'] ? 'Problem' : 'OK',
        $tags,
        $commentHtml
    );

    renderPage('Server details', $content, $client);
}

function requireClientPage(): array
{
    $client = currentClient();
    if ($client === null) {
        redirectTo('/login');
        exit;
    }

    return $client;
}

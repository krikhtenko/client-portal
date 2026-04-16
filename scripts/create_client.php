<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/database.php';

if ($argc < 5) {
    fwrite(
        STDERR,
        "Usage: php scripts/create_client.php <name> <login> <password> <tag_ids_comma_separated>\n" .
        "Example: php scripts/create_client.php \"Acme Ltd\" acme \"StrongPass123\" \"12,34,56\"\n"
    );
    exit(1);
}

$name = trim($argv[1]);
$login = trim($argv[2]);
$password = (string) $argv[3];
$tagIds = array_values(array_unique(array_filter(array_map(
    static fn (string $value): int => (int) trim($value),
    explode(',', $argv[4])
), static fn (int $value): bool => $value > 0)));

if ($name === '' || $login === '' || $password === '' || $tagIds === []) {
    fwrite(STDERR, "All arguments must be non-empty and at least one valid tag id is required.\n");
    exit(1);
}

$portalDb = portalDb();
$rackDb = rackTablesDb();

$placeholders = implode(', ', array_fill(0, count($tagIds), '?'));
$tagStatement = $rackDb->prepare(
    "SELECT id, tag
     FROM TagTree
     WHERE id IN ({$placeholders})
     ORDER BY tag ASC"
);
$tagStatement->execute($tagIds);
$existingTags = $tagStatement->fetchAll();

if (count($existingTags) !== count($tagIds)) {
    $foundIds = array_map(static fn (array $row): int => (int) $row['id'], $existingTags);
    $missing = array_values(array_diff($tagIds, $foundIds));
    fwrite(STDERR, 'Unknown RackTables tag ids: ' . implode(', ', $missing) . PHP_EOL);
    exit(1);
}

$checkStatement = $portalDb->prepare('SELECT id FROM client_account WHERE login = :login LIMIT 1');
$checkStatement->execute(['login' => $login]);
if ($checkStatement->fetchColumn() !== false) {
    fwrite(STDERR, "Client with login '{$login}' already exists.\n");
    exit(1);
}

$passwordHash = password_hash($password, PASSWORD_ARGON2ID);
if ($passwordHash === false) {
    fwrite(STDERR, "Failed to hash password.\n");
    exit(1);
}

$portalDb->beginTransaction();

try {
    $insertClient = $portalDb->prepare(
        'INSERT INTO client_account (name, login, password_hash, status, locale)
         VALUES (:name, :login, :password_hash, :status, :locale)'
    );
    $insertClient->execute([
        'name' => $name,
        'login' => $login,
        'password_hash' => $passwordHash,
        'status' => 'active',
        'locale' => 'en',
    ]);

    $clientId = (int) $portalDb->lastInsertId();
    $insertTag = $portalDb->prepare(
        'INSERT INTO client_account_tag (client_id, racktables_tag_id)
         VALUES (:client_id, :racktables_tag_id)'
    );

    foreach ($tagIds as $tagId) {
        $insertTag->execute([
            'client_id' => $clientId,
            'racktables_tag_id' => $tagId,
        ]);
    }

    $portalDb->commit();
} catch (Throwable $exception) {
    $portalDb->rollBack();
    fwrite(STDERR, "Failed to create client: {$exception->getMessage()}\n");
    exit(1);
}

fwrite(STDOUT, "Client created successfully.\n");
fwrite(STDOUT, "Client ID: {$clientId}\n");
fwrite(STDOUT, "Login: {$login}\n");
fwrite(STDOUT, "Assigned tags:\n");

foreach ($existingTags as $tag) {
    fwrite(STDOUT, sprintf("- [%d] %s\n", (int) $tag['id'], (string) $tag['tag']));
}

<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/database.php';

$search = $argv[1] ?? '';

$sql = 'SELECT id, parent_id, tag, is_assignable, description
        FROM TagTree';

$params = [];
if ($search !== '') {
    $sql .= ' WHERE tag LIKE :search OR description LIKE :search';
    $params['search'] = '%' . $search . '%';
}

$sql .= ' ORDER BY tag ASC, id ASC';

$statement = rackTablesDb()->prepare($sql);
$statement->execute($params);
$rows = $statement->fetchAll();

if ($rows === []) {
    fwrite(STDOUT, "No tags found.\n");
    exit(0);
}

printf("%-8s %-10s %-12s %-40s %s\n", 'ID', 'PARENT_ID', 'ASSIGNABLE', 'TAG', 'DESCRIPTION');
printf("%'-8s %'-10s %'-12s %'-40s %'-20s\n", '', '', '', '', '');

foreach ($rows as $row) {
    printf(
        "%-8d %-10s %-12s %-40s %s\n",
        (int) $row['id'],
        $row['parent_id'] ?? '-',
        $row['is_assignable'],
        (string) $row['tag'],
        (string) ($row['description'] ?? '')
    );
}

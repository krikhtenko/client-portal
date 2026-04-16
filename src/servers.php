<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function clientTagIds(int $clientId): array
{
    $statement = portalDb()->prepare(
        'SELECT racktables_tag_id
         FROM client_account_tag
         WHERE client_id = :client_id
         ORDER BY racktables_tag_id'
    );
    $statement->execute(['client_id' => $clientId]);

    return array_map('intval', array_column($statement->fetchAll(), 'racktables_tag_id'));
}

function fetchClientServers(int $clientId, string $search, ?int $tagId, int $page, int $limit): array
{
    $clientTagIds = clientTagIds($clientId);
    if ($clientTagIds === []) {
        return [
            'items' => [],
            'page' => $page,
            'limit' => $limit,
            'total' => 0,
        ];
    }

    $offset = ($page - 1) * $limit;
    $searchLike = '%' . $search . '%';
    $tagPlaceholders = implode(', ', array_fill(0, count($clientTagIds), '?'));

    $where = [
        "owner_ts.entity_realm = 'object'",
        "owner_ts.tag_id IN ({$tagPlaceholders})",
    ];

    $params = $clientTagIds;

    if ($search !== '') {
        $where[] = '(o.name LIKE ? OR o.label LIKE ? OR INET_NTOA(ip4.ip) LIKE ?)';
        array_push($params, $searchLike, $searchLike, $searchLike);
    }

    if ($tagId !== null) {
        $where[] = 'EXISTS (
            SELECT 1
            FROM TagStorage filter_ts
            WHERE filter_ts.entity_realm = \'object\'
              AND filter_ts.entity_id = o.id
              AND filter_ts.tag_id = ?
        )';
        $params[] = $tagId;
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "
        SELECT COUNT(DISTINCT o.id) AS total
        FROM Object o
        INNER JOIN TagStorage owner_ts
            ON owner_ts.entity_id = o.id
        LEFT JOIN IPv4Allocation ip4
            ON ip4.object_id = o.id
        WHERE {$whereSql}
    ";

    $countStatement = rackTablesDb()->prepare($countSql);
    $countStatement->execute($params);
    $total = (int) $countStatement->fetchColumn();

    $itemsSql = "
        SELECT
            o.id,
            o.name,
            o.label,
            o.asset_no,
            o.objtype_id,
            o.has_problems,
            MIN(INET_NTOA(ip4.ip)) AS primary_ip,
            (
                SELECT MIN(rack.name)
                FROM RackSpace rs
                INNER JOIN Object rack ON rack.id = rs.rack_id
                WHERE rs.object_id = o.id
            ) AS rack_name,
            GROUP_CONCAT(DISTINCT tag_tree.tag ORDER BY tag_tree.tag SEPARATOR ',') AS tags
        FROM Object o
        INNER JOIN TagStorage owner_ts
            ON owner_ts.entity_id = o.id
        LEFT JOIN IPv4Allocation ip4
            ON ip4.object_id = o.id
        LEFT JOIN TagStorage all_ts
            ON all_ts.entity_realm = 'object'
           AND all_ts.entity_id = o.id
        LEFT JOIN TagTree tag_tree
            ON tag_tree.id = all_ts.tag_id
        WHERE {$whereSql}
        GROUP BY o.id, o.name, o.label, o.asset_no, o.objtype_id, o.has_problems
        ORDER BY o.name ASC
        LIMIT ? OFFSET ?
    ";

    $statement = rackTablesDb()->prepare($itemsSql);
    $statement->execute([...$params, $limit, $offset]);

    $items = array_map(static function (array $row): array {
        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'label' => $row['label'],
            'asset_no' => $row['asset_no'],
            'objtype_id' => (int) $row['objtype_id'],
            'has_problems' => $row['has_problems'] === 'yes',
            'primary_ip' => $row['primary_ip'],
            'rack_name' => $row['rack_name'],
            'tags' => $row['tags'] !== null && $row['tags'] !== ''
                ? explode(',', $row['tags'])
                : [],
        ];
    }, $statement->fetchAll());

    return [
        'items' => $items,
        'page' => $page,
        'limit' => $limit,
        'total' => $total,
    ];
}

function fetchClientServerById(int $clientId, int $serverId): ?array
{
    $clientTagIds = clientTagIds($clientId);
    if ($clientTagIds === []) {
        return null;
    }

    $tagPlaceholders = implode(', ', array_fill(0, count($clientTagIds), '?'));
    $statement = rackTablesDb()->prepare(
        "SELECT
            o.id,
            o.name,
            o.label,
            o.asset_no,
            o.objtype_id,
            o.has_problems,
            o.comment,
            MIN(INET_NTOA(ip4.ip)) AS primary_ip,
            (
                SELECT MIN(rack.name)
                FROM RackSpace rs
                INNER JOIN Object rack ON rack.id = rs.rack_id
                WHERE rs.object_id = o.id
            ) AS rack_name,
            GROUP_CONCAT(DISTINCT tag_tree.tag ORDER BY tag_tree.tag SEPARATOR ',') AS tags
         FROM Object o
         INNER JOIN TagStorage owner_ts
             ON owner_ts.entity_realm = 'object'
            AND owner_ts.entity_id = o.id
         LEFT JOIN IPv4Allocation ip4
             ON ip4.object_id = o.id
         LEFT JOIN TagStorage all_ts
             ON all_ts.entity_realm = 'object'
            AND all_ts.entity_id = o.id
         LEFT JOIN TagTree tag_tree
             ON tag_tree.id = all_ts.tag_id
         WHERE owner_ts.tag_id IN ({$tagPlaceholders})
           AND o.id = ?
         GROUP BY o.id, o.name, o.label, o.asset_no, o.objtype_id, o.has_problems, o.comment
         LIMIT 1"
    );
    $statement->execute([...$clientTagIds, $serverId]);
    $row = $statement->fetch();

    if (!is_array($row)) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'label' => $row['label'],
        'asset_no' => $row['asset_no'],
        'objtype_id' => (int) $row['objtype_id'],
        'has_problems' => $row['has_problems'] === 'yes',
        'primary_ip' => $row['primary_ip'],
        'rack_name' => $row['rack_name'],
        'comment' => $row['comment'],
        'tags' => $row['tags'] !== null && $row['tags'] !== ''
            ? explode(',', $row['tags'])
            : [],
    ];
}

function handleServersList(): void
{
    $client = requireClient();
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 20)));
    $search = trim((string) ($_GET['search'] ?? ''));
    $tagId = isset($_GET['tag']) && $_GET['tag'] !== '' ? (int) $_GET['tag'] : null;

    jsonResponse(200, fetchClientServers((int) $client['id'], $search, $tagId, $page, $limit));
}

function handleServerDetails(int $serverId): void
{
    $client = requireClient();
    $server = fetchClientServerById((int) $client['id'], $serverId);

    if ($server === null) {
        jsonResponse(403, ['message' => 'Access denied']);
        return;
    }

    jsonResponse(200, ['server' => $server]);
}

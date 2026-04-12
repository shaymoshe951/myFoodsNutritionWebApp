<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db.php';

if (!nutrition_sync_migrated($con) || !nutrition_sync_log_table_exists($con)) {
    nutrition_api_json_exit(503, [
        'error' => 'sync_schema_missing',
        'hint' => 'Run sql/sync_daily_items_migration.sql on the database.',
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    nutrition_api_json_exit(405, ['error' => 'method_not_allowed']);
}

$since = isset($_GET['since_id']) ? (int)$_GET['since_id'] : 0;
if ($since < 0) {
    $since = 0;
}

$limit = 500;

$stmt = $con->prepare(
    'SELECT id, entity_type, entity_uid, action, payload_json FROM sync_change_log WHERE id > ? ORDER BY id ASC LIMIT ?'
);
$stmt->bind_param('ii', $since, $limit);
$stmt->execute();
$res = $stmt->get_result();

$changes = [];
$maxId = $since;
while ($row = $res->fetch_assoc()) {
    $id = (int)$row['id'];
    $maxId = max($maxId, $id);
    $rawPayload = $row['payload_json'];
    if (is_string($rawPayload)) {
        $payload = json_decode($rawPayload, true);
    } else {
        $payload = $rawPayload;
    }
    if (!is_array($payload)) {
        $payload = null;
    }
    $changes[] = [
        'id' => $id,
        'entity_type' => (string)$row['entity_type'],
        'entity_uid' => (int)$row['entity_uid'],
        'action' => (string)$row['action'],
        'payload' => $payload,
    ];
}
$stmt->close();

$syncLogRowCount = 0;
try {
    $cntRes = $con->query('SELECT COUNT(*) AS c FROM sync_change_log');
    if ($cntRes) {
        $cr = $cntRes->fetch_assoc();
        $syncLogRowCount = (int) ($cr['c'] ?? 0);
        $cntRes->free();
    }
} catch (Throwable $e) {
    $syncLogRowCount = -1;
}

echo json_encode(
    [
        'changes' => $changes,
        'next_since_id' => $maxId,
        'meta' => [
            'sync_change_log_rows' => $syncLogRowCount,
        ],
    ],
    JSON_UNESCAPED_UNICODE
);

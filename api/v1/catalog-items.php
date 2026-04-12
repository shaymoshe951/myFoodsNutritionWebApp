<?php

declare(strict_types=1);

/**
 * Full export of `table_items_data` for offline clients (iOS GRDB mirror).
 * Auth: same Bearer token as other api/v1 endpoints.
 */
require_once __DIR__ . '/includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    nutrition_api_json_exit(405, ['error' => 'method_not_allowed']);
}

$result = mysqli_query($con, 'SELECT * FROM `table_items_data`');
if (!$result) {
    nutrition_api_json_exit(500, ['error' => 'query_failed']);
}

$items = [];
while ($row = mysqli_fetch_assoc($result)) {
    $uid = (int) ($row['itemUID'] ?? 0);
    $name = (string) ($row['itemName'] ?? '');
    $isExt = (int) ($row['isExtended'] ?? 0);
    $nutrients = [];
    foreach ($row as $k => $v) {
        if (!is_string($k) || !str_starts_with($k, '_')) {
            continue;
        }
        $n = substr($k, 1);
        if ($n === '') {
            continue;
        }
        $fv = is_numeric($v) ? (float) $v : 0.0;
        $nutrients[$n] = $fv;
    }
    $items[] = [
        'itemUID' => $uid,
        'itemName' => $name,
        'isExtended' => $isExt,
        'nutrients' => $nutrients,
    ];
}

echo json_encode(
    [
        'generated_at' => gmdate('c'),
        'item_count' => count($items),
        'items' => $items,
    ],
    JSON_UNESCAPED_UNICODE
);

<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db.php';

if (!nutrition_sync_migrated($con) || !nutrition_sync_log_table_exists($con)) {
    nutrition_api_json_exit(503, [
        'error' => 'sync_schema_missing',
        'hint' => 'Run sql/sync_daily_items_migration.sql on the database.',
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    nutrition_api_json_exit(405, ['error' => 'method_not_allowed']);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?? '', true);
if (!is_array($data) || !isset($data['operations']) || !is_array($data['operations'])) {
    nutrition_api_json_exit(400, ['error' => 'invalid_body', 'expected' => ['operations' => []]]);
}

$results = [];

try {
    $con->begin_transaction();

    foreach ($data['operations'] as $op) {
        if (!is_array($op)) {
            continue;
        }
        $kind = $op['op'] ?? '';
        if ($kind === 'delete') {
            $clientUuid = isset($op['client_uuid']) ? (string)$op['client_uuid'] : '';
            $serverUid = isset($op['server_uid']) ? (int)$op['server_uid'] : 0;
            $incomingAt = isset($op['updated_at']) ? (string)$op['updated_at'] : '';

            if ($serverUid <= 0 || $incomingAt === '') {
                $results[] = ['client_uuid' => $clientUuid, 'server_uid' => $serverUid > 0 ? $serverUid : null, 'updated_at' => $incomingAt];
                continue;
            }

            $row = nutrition_sync_fetch_daily_by_uid($con, $serverUid);
            if (!$row) {
                $results[] = ['client_uuid' => $clientUuid, 'server_uid' => $serverUid, 'updated_at' => $incomingAt];
                continue;
            }
            $alreadyDeleted = ($row['deleted_at'] !== null && $row['deleted_at'] !== '');
            if ($alreadyDeleted) {
                $results[] = [
                    'client_uuid' => $clientUuid ?: (string)($row['client_uuid'] ?? ''),
                    'server_uid' => $serverUid,
                    'updated_at' => (string)$row['updated_at'],
                ];
                continue;
            }

            if (strcmp((string)$row['updated_at'], $incomingAt) > 0) {
                $results[] = [
                    'client_uuid' => $clientUuid ?: (string)($row['client_uuid'] ?? ''),
                    'server_uid' => $serverUid,
                    'updated_at' => (string)$row['updated_at'],
                ];
                continue;
            }

            $nowDel = nutrition_sync_now_iso();
            $stmt = $con->prepare(
                'UPDATE table_daily_items SET deleted_at = ?, updated_at = ? WHERE UID = ? AND (deleted_at IS NULL OR deleted_at = \'\')'
            );
            $stmt->bind_param('ssi', $nowDel, $nowDel, $serverUid);
            $stmt->execute();
            $stmt->close();

            $payload = nutrition_sync_daily_payload(
                $serverUid,
                (string)$row['itmDate'],
                (string)$row['itemName'],
                (int)$row['quantity'],
                (string)$row['mealTimeSlot'],
                (string)$row['itmTime'],
                $nowDel,
                $nowDel
            );
            nutrition_sync_append_log($con, 'daily_item', $serverUid, 'delete', $payload);

            $results[] = [
                'client_uuid' => $clientUuid ?: (string)($row['client_uuid'] ?? ''),
                'server_uid' => $serverUid,
                'updated_at' => $nowDel,
            ];
            continue;
        }

        if ($kind !== 'upsert') {
            continue;
        }

        $clientUuid = isset($op['client_uuid']) ? trim((string)$op['client_uuid']) : '';
        $serverUid = isset($op['server_uid']) ? (int)$op['server_uid'] : 0;
        $itmDate = isset($op['itm_date']) ? (string)$op['itm_date'] : '';
        $itemName = isset($op['item_name']) ? (string)$op['item_name'] : '';
        $quantity = isset($op['quantity']) ? (int)$op['quantity'] : 0;
        $meal = isset($op['meal_time_slot']) ? (string)$op['meal_time_slot'] : '';
        $itmTime = isset($op['itm_time']) ? (string)$op['itm_time'] : '';
        $incomingAt = isset($op['updated_at']) ? (string)$op['updated_at'] : '';

        if ($clientUuid === '' || $itmDate === '' || $itemName === '' || $incomingAt === '') {
            $results[] = ['client_uuid' => $clientUuid, 'server_uid' => null, 'updated_at' => $incomingAt];
            continue;
        }

        $row = null;
        if ($serverUid > 0) {
            $row = nutrition_sync_fetch_daily_by_uid($con, $serverUid);
        }
        if (!$row) {
            $row = nutrition_sync_fetch_daily_by_client_uuid($con, $clientUuid);
        }

        if ($row) {
            if (strcmp((string)$row['updated_at'], $incomingAt) > 0) {
                $results[] = [
                    'client_uuid' => $clientUuid,
                    'server_uid' => (int)$row['UID'],
                    'updated_at' => (string)$row['updated_at'],
                ];
                continue;
            }

            $uid = (int)$row['UID'];
            $stmt = $con->prepare(
                'UPDATE table_daily_items SET itmDate = ?, itemName = ?, quantity = ?, mealTimeSlot = ?, itmTime = ?,
                 updated_at = ?, deleted_at = NULL, client_uuid = COALESCE(client_uuid, ?) WHERE UID = ?'
            );
            $stmt->bind_param('ssissssi', $itmDate, $itemName, $quantity, $meal, $itmTime, $incomingAt, $clientUuid, $uid);
            $stmt->execute();
            $stmt->close();

            $payload = nutrition_sync_daily_payload($uid, $itmDate, $itemName, $quantity, $meal, $itmTime, $incomingAt, null);
            nutrition_sync_append_log($con, 'daily_item', $uid, 'upsert', $payload);

            $results[] = ['client_uuid' => $clientUuid, 'server_uid' => $uid, 'updated_at' => $incomingAt];
            continue;
        }

        $stmt = $con->prepare(
            'INSERT INTO table_daily_items (itmDate, itemName, quantity, mealTimeSlot, itmTime, client_uuid, updated_at, deleted_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL)'
        );
        $stmt->bind_param('ssissss', $itmDate, $itemName, $quantity, $meal, $itmTime, $clientUuid, $incomingAt);
        $stmt->execute();
        $newId = (int)$stmt->insert_id;
        $stmt->close();

        $payload = nutrition_sync_daily_payload($newId, $itmDate, $itemName, $quantity, $meal, $itmTime, $incomingAt, null);
        nutrition_sync_append_log($con, 'daily_item', $newId, 'upsert', $payload);

        $results[] = ['client_uuid' => $clientUuid, 'server_uid' => $newId, 'updated_at' => $incomingAt];
    }

    $con->commit();
} catch (Throwable $e) {
    $con->rollback();
    nutrition_api_json_exit(500, ['error' => 'push_failed']);
}

echo json_encode(['results' => $results], JSON_UNESCAPED_UNICODE);

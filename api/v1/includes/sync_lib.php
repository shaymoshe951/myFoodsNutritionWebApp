<?php
/**
 * Shared helpers for sync_change_log and daily_item payloads (web + API).
 */

function nutrition_sync_migrated(mysqli $con): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $res = @$con->query("SHOW COLUMNS FROM table_daily_items LIKE 'updated_at'");
    $cache = $res && $res->num_rows > 0;
    return $cache;
}

function nutrition_sync_log_table_exists(mysqli $con): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $res = @$con->query("SHOW TABLES LIKE 'sync_change_log'");
    $cache = $res && $res->num_rows > 0;
    return $cache;
}

function nutrition_sync_now_iso(): string
{
    $t = microtime(true);
    $sec = (int)floor($t);
    $frac = (int)round(($t - $sec) * 1000000);
    return gmdate('Y-m-d\TH:i:s', $sec) . sprintf('.%06dZ', $frac);
}

function nutrition_sync_daily_payload(
    int $uid,
    string $itmDate,
    string $itemName,
    int $quantity,
    string $mealTimeSlot,
    string $itmTime,
    string $updatedAt,
    ?string $deletedAt = null
): array {
    $p = [
        'UID' => $uid,
        'itmDate' => $itmDate,
        'itemName' => $itemName,
        'quantity' => $quantity,
        'mealTimeSlot' => $mealTimeSlot,
        'itmTime' => $itmTime,
        'updated_at' => $updatedAt,
    ];
    if ($deletedAt !== null && $deletedAt !== '') {
        $p['deleted_at'] = $deletedAt;
    }
    return $p;
}

function nutrition_sync_append_log(mysqli $con, string $entityType, int $entityUid, string $action, array $payload): bool
{
    if (!nutrition_sync_log_table_exists($con)) {
        return false;
    }
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $stmt = $con->prepare(
        'INSERT INTO sync_change_log (entity_type, entity_uid, action, payload_json) VALUES (?, ?, ?, ?)'
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('siss', $entityType, $entityUid, $action, $json);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function nutrition_sync_fetch_daily_by_uid(mysqli $con, int $uid): ?array
{
    $stmt = $con->prepare(
        'SELECT UID, itmDate, itemName, quantity, mealTimeSlot, itmTime, updated_at, deleted_at, client_uuid
         FROM table_daily_items WHERE UID = ? LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function nutrition_sync_fetch_daily_by_client_uuid(mysqli $con, string $clientUuid): ?array
{
    $stmt = $con->prepare(
        'SELECT UID, itmDate, itemName, quantity, mealTimeSlot, itmTime, updated_at, deleted_at, client_uuid
         FROM table_daily_items WHERE client_uuid = ? LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $clientUuid);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

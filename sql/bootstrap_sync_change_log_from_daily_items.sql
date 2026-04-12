-- One-time: populate sync_change_log from existing table_daily_items so GET /sync/pull can deliver
-- historical rows to the iOS app (pull only streams the change log, not a full table scan).
--
-- Run in phpMyAdmin after sql/sync_daily_items_migration.sql. Backup first.
-- If sync_change_log already has entries from live sync, use only the "missing UIDs" variant at the bottom.

-- Variant A — empty or nearly empty log (typical right after migration):
INSERT INTO sync_change_log (entity_type, entity_uid, action, payload_json)
SELECT
  'daily_item',
  d.UID,
  'upsert',
  JSON_OBJECT(
    'UID', d.UID,
    'itmDate', DATE_FORMAT(d.itmDate, '%Y-%m-%d'),
    'itemName', d.itemName,
    'quantity', d.quantity,
    'mealTimeSlot', COALESCE(d.mealTimeSlot, ''),
    'itmTime', COALESCE(TIME_FORMAT(d.itmTime, '%H:%i'), '00:00'),
    'updated_at', d.updated_at
  )
FROM table_daily_items d
WHERE (d.deleted_at IS NULL OR d.deleted_at = '')
  AND NOT EXISTS (
    SELECT 1 FROM sync_change_log s
    WHERE s.entity_type = 'daily_item' AND s.entity_uid = d.UID
  );

-- If the INSERT above reports 0 rows affected, every UID already appears in sync_change_log at least once.
-- In that case historical data was already bootstrapped or all rows were logged by the app/web.

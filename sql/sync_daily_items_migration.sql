-- Run once on MySQL (phpMyAdmin on Hostinger) before using the sync API.
-- Backup `table_daily_items` first.

ALTER TABLE `table_daily_items`
  ADD COLUMN `client_uuid` VARCHAR(36) NULL DEFAULT NULL AFTER `UID`,
  ADD COLUMN `updated_at` VARCHAR(40) NOT NULL DEFAULT '1970-01-01T00:00:00.000000Z' AFTER `itmTime`,
  ADD COLUMN `deleted_at` VARCHAR(40) NULL DEFAULT NULL AFTER `updated_at`,
  ADD UNIQUE KEY `uk_daily_client_uuid` (`client_uuid`),
  ADD KEY `idx_daily_date_not_deleted` (`itmDate`, `deleted_at`);

-- Backfill timestamps for existing rows (UTC ISO-8601 with microseconds).
UPDATE `table_daily_items`
SET `updated_at` = CONCAT(REPLACE(UTC_TIMESTAMP(6), ' ', 'T'), 'Z')
WHERE `updated_at` = '1970-01-01T00:00:00.000000Z';

CREATE TABLE IF NOT EXISTS `sync_change_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entity_type` VARCHAR(32) NOT NULL,
  `entity_uid` INT NOT NULL,
  `action` VARCHAR(16) NOT NULL,
  `payload_json` JSON NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  KEY `idx_sync_since` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

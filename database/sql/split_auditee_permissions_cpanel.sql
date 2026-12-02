-- Adds the permissions introduced by migration 2026_11_27_000001_split_auditee_readonly_permissions
-- (assessments.result.view, spreadsheet.use) and grants them to the admin role. Repeatable.
-- Profile checkboxes are then set from Admin > Manage Akses (Simpan syncs every user of that profile).
-- After running: php artisan permission:cache-reset

SET NAMES utf8mb4;

INSERT INTO `permissions` (`name`, `guard_name`, `created_at`, `updated_at`)
SELECT 'assessments.result.view', 'web', NOW(), NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'assessments.result.view' AND `guard_name` = 'web');

INSERT INTO `permissions` (`name`, `guard_name`, `created_at`, `updated_at`)
SELECT 'spreadsheet.use', 'web', NOW(), NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'spreadsheet.use' AND `guard_name` = 'web');

INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.`id`, r.`id`
FROM `permissions` p
JOIN `roles` r ON r.`name` = 'admin' AND r.`guard_name` = 'web'
WHERE p.`guard_name` = 'web' AND p.`name` IN ('assessments.result.view', 'spreadsheet.use');

-- Register migration so 'php artisan migrate' does not rerun it and reset profile checkboxes
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_27_000001_split_auditee_readonly_permissions', 99 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_27_000001_split_auditee_readonly_permissions');

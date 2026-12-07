-- Grants default read-only Detail & Evidence permission (assessments.view) to the Auditee (viewer) profile
-- and existing approved Auditee users. Repeatable.
-- Equivalent to migration 2026_12_03_000001_enable_auditee_readonly_detail_view.
-- After running: php artisan permission:cache-reset

SET NAMES utf8mb4;

INSERT INTO `permissions` (`name`, `guard_name`, `created_at`, `updated_at`)
SELECT 'assessments.view', 'web', NOW(), NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'assessments.view' AND `guard_name` = 'web');

INSERT IGNORE INTO `trs_access_profile_permissions` (`access_profile_id`, `permission_name`, `created_at`, `updated_at`)
SELECT ap.`access_profile_id`, 'assessments.view', NOW(), NOW()
FROM `mst_access_profiles` ap
WHERE ap.`access_profile_key` = 'viewer';

INSERT IGNORE INTO `model_has_permissions` (`permission_id`, `model_type`, `model_id`)
SELECT p.`id`, 'user', u.`id`
FROM `users` u
JOIN `permissions` p ON p.`name` = 'assessments.view' AND p.`guard_name` = 'web'
WHERE u.`role` = 'user' AND u.`access_profile` = 'viewer';

-- Register migration so 'php artisan migrate' does not rerun it and reset profile checkboxes
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_03_000001_enable_auditee_readonly_detail_view', 99 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_03_000001_enable_auditee_readonly_detail_view');

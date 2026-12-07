-- Auditee self-assessment: tables, mst_evidence.created_by, and the assessments.self-assess permission.
-- Equivalent to migrations:
--   2026_12_04_000001_create_self_assessment_tables
--   2026_12_04_000002_add_self_assess_permission_to_viewer_profile
-- Repeatable. Run only where 'php artisan migrate' cannot be used.
-- After running: php artisan permission:cache-reset

SET NAMES utf8mb4;

-- 1. Assignment: one row per auditee per assessment
CREATE TABLE IF NOT EXISTS `trs_self_assessment_assignments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `eval_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `assigned_by` bigint unsigned DEFAULT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'assigned',
  `assessor_note` text COLLATE utf8mb4_unicode_ci,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sa_assignment_eval_user_unique` (`eval_id`,`user_id`),
  KEY `trs_self_assessment_assignments_assigned_by_foreign` (`assigned_by`),
  KEY `sa_assignment_user_status_idx` (`user_id`,`status`),
  CONSTRAINT `sa_assignment_eval_fk` FOREIGN KEY (`eval_id`) REFERENCES `mst_eval` (`eval_id`) ON DELETE CASCADE,
  CONSTRAINT `trs_self_assessment_assignments_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `trs_self_assessment_assignments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. GAMOs assigned to each auditee
CREATE TABLE IF NOT EXISTS `trs_self_assessment_gamos` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `assignment_id` bigint unsigned NOT NULL,
  `objective_id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sa_gamo_assignment_obj_unique` (`assignment_id`,`objective_id`),
  KEY `sa_gamo_objective_idx` (`objective_id`),
  CONSTRAINT `sa_gamo_assignment_fk` FOREIGN KEY (`assignment_id`) REFERENCES `trs_self_assessment_assignments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Auditee answers (N/P/L/F + evidence) per activity; official values stay in trs_activityeval
CREATE TABLE IF NOT EXISTS `trs_self_assessment_entries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `assignment_id` bigint unsigned NOT NULL,
  `eval_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `activity_id` bigint unsigned NOT NULL,
  `level_achieved` enum('N','P','L','F') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `evidence` text COLLATE utf8mb4_unicode_ci,
  `evidence_names` json DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `adopted_at` timestamp NULL DEFAULT NULL,
  `adopted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sa_entry_assignment_activity_unique` (`assignment_id`,`activity_id`),
  KEY `trs_self_assessment_entries_user_id_foreign` (`user_id`),
  KEY `trs_self_assessment_entries_adopted_by_foreign` (`adopted_by`),
  KEY `sa_entry_activity_fk` (`activity_id`),
  KEY `sa_entry_eval_user_idx` (`eval_id`,`user_id`),
  CONSTRAINT `sa_entry_activity_fk` FOREIGN KEY (`activity_id`) REFERENCES `mst_activities` (`activity_id`) ON DELETE CASCADE,
  CONSTRAINT `sa_entry_assignment_fk` FOREIGN KEY (`assignment_id`) REFERENCES `trs_self_assessment_assignments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sa_entry_eval_fk` FOREIGN KEY (`eval_id`) REFERENCES `mst_eval` (`eval_id`) ON DELETE CASCADE,
  CONSTRAINT `trs_self_assessment_entries_adopted_by_foreign` FOREIGN KEY (`adopted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `trs_self_assessment_entries_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. mst_evidence.created_by: owner of an evidence row (auditee may edit only their own)
SET @has_created_by := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mst_evidence' AND COLUMN_NAME = 'created_by'
);
SET @sql := IF(@has_created_by = 0,
  'ALTER TABLE `mst_evidence`
     ADD COLUMN `created_by` bigint unsigned DEFAULT NULL AFTER `organization_id`,
     ADD KEY `mst_evidence_created_by_foreign` (`created_by`),
     ADD CONSTRAINT `mst_evidence_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 5. Permission assessments.self-assess for Admin role, Auditee (viewer) profile, and existing Auditee users
INSERT INTO `permissions` (`name`, `guard_name`, `created_at`, `updated_at`)
SELECT 'assessments.self-assess', 'web', NOW(), NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'assessments.self-assess' AND `guard_name` = 'web');

INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.`id`, r.`id`
FROM `permissions` p
JOIN `roles` r ON r.`name` = 'admin' AND r.`guard_name` = 'web'
WHERE p.`name` = 'assessments.self-assess' AND p.`guard_name` = 'web';

INSERT IGNORE INTO `trs_access_profile_permissions` (`access_profile_id`, `permission_name`, `created_at`, `updated_at`)
SELECT ap.`access_profile_id`, 'assessments.self-assess', NOW(), NOW()
FROM `mst_access_profiles` ap
WHERE ap.`access_profile_key` = 'viewer';

INSERT IGNORE INTO `model_has_permissions` (`permission_id`, `model_type`, `model_id`)
SELECT p.`id`, 'user', u.`id`
FROM `users` u
JOIN `permissions` p ON p.`name` = 'assessments.self-assess' AND p.`guard_name` = 'web'
WHERE u.`role` = 'user' AND u.`access_profile` = 'viewer';

-- 6. Register migrations so 'php artisan migrate' does not rerun them
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_04_000001_create_self_assessment_tables', 99 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_04_000001_create_self_assessment_tables');

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_04_000002_add_self_assess_permission_to_viewer_profile', 99 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_04_000002_add_self_assess_permission_to_viewer_profile');

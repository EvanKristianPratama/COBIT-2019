-- COBIT 2019 role assignment per user (RACI-driven Auditee access). See docs/specs/cobit-role-access.md.
-- Equivalent to migration 2026_11_30_000001_create_trs_usercobitrole_table. Repeatable.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `trs_usercobitrole` (
    `user_id` BIGINT UNSIGNED NOT NULL,
    `role_id` BIGINT UNSIGNED NOT NULL,
    `assigned_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`user_id`, `role_id`),
    KEY `trs_usercobitrole_role_id_foreign` (`role_id`),
    KEY `trs_usercobitrole_assigned_by_foreign` (`assigned_by`),
    CONSTRAINT `trs_usercobitrole_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `trs_usercobitrole_role_id_foreign`
        FOREIGN KEY (`role_id`) REFERENCES `mst_roles` (`role_id`) ON DELETE CASCADE,
    CONSTRAINT `trs_usercobitrole_assigned_by_foreign`
        FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Register migration so 'php artisan migrate' does not recreate the table
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_30_000001_create_trs_usercobitrole_table', 99 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_000001_create_trs_usercobitrole_table');

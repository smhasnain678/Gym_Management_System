-- ============================================================
-- WarmUp — Gym Management System
-- Complete Database Schema & Default Seed Data (warmup.sql)
-- Version: 2.1-FINAL | FYP Edition
-- Compatible with: MySQL 8.0+ / MariaDB 10.4+
-- Import via: phpMyAdmin > Import > Select this file
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET time_zone = '+00:00';

-- ============================================================
-- CREATE DATABASE
-- ============================================================

CREATE DATABASE IF NOT EXISTS `warmup`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `warmup`;

-- ============================================================
-- TABLE 1: users
-- Purpose: Multi-role authentication & account management.
-- v2.1: Added role ENUM (admin, trainer, receptionist, member).
-- ============================================================

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `id`                 BIGINT UNSIGNED                                  NOT NULL AUTO_INCREMENT,
    `name`               VARCHAR(100)                                     NOT NULL,
    `email`              VARCHAR(150)                                     NOT NULL,
    `role`               ENUM('admin','trainer','receptionist','member')  NOT NULL,
    `password`           VARCHAR(255)                                     NOT NULL,
    `phone`              VARCHAR(20)                                      NULL DEFAULT NULL,
    `profile_photo`      VARCHAR(255)                                     NULL DEFAULT NULL,
    `is_active`          TINYINT(1)                                       NOT NULL DEFAULT 1,
    `last_login_at`      TIMESTAMP                                        NULL DEFAULT NULL,
    `email_verified_at`  TIMESTAMP                                        NULL DEFAULT NULL,
    `remember_token`     VARCHAR(100)                                     NULL DEFAULT NULL,
    `created_at`         TIMESTAMP                                        NULL DEFAULT NULL,
    `updated_at`         TIMESTAMP                                        NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 2: gym_settings
-- Purpose: Single-row config table for gym branding and locale.
-- ============================================================

DROP TABLE IF EXISTS `gym_settings`;
CREATE TABLE `gym_settings` (
    `id`                    BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `gym_name`              VARCHAR(150)        NOT NULL,
    `gym_logo`              VARCHAR(255)        NULL DEFAULT NULL,
    `primary_color`         VARCHAR(7)          NULL DEFAULT '#22C55E',
    `secondary_color`       VARCHAR(7)          NULL DEFAULT '#16A34A',
    `brand_split_position`  INT                 NULL DEFAULT NULL,
    `owner_name`            VARCHAR(100)        NOT NULL,
    `contact_email`         VARCHAR(150)        NULL DEFAULT NULL,
    `contact_phone`         VARCHAR(20)         NULL DEFAULT NULL,
    `address`               TEXT                NULL DEFAULT NULL,
    `country`               VARCHAR(100)        NOT NULL DEFAULT 'Pakistan',
    `city`                  VARCHAR(100)        NULL DEFAULT NULL,
    `currency`              VARCHAR(10)         NOT NULL DEFAULT 'PKR',
    `currency_symbol`       VARCHAR(10)         NOT NULL DEFAULT 'Rs',
    `timezone`              VARCHAR(60)         NOT NULL DEFAULT 'Asia/Karachi',
    `language`              VARCHAR(10)         NOT NULL DEFAULT 'en',
    `theme`                 VARCHAR(20)         NOT NULL DEFAULT 'light',
    `date_format`           VARCHAR(20)         NOT NULL DEFAULT 'd/m/Y',
    `time_format`           VARCHAR(10)         NOT NULL DEFAULT '12h',
    `created_at`            TIMESTAMP           NULL DEFAULT NULL,
    `updated_at`            TIMESTAMP           NULL DEFAULT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 3: membership_plans
-- Purpose: Reusable plan templates (Monthly, Quarterly, Yearly).
-- ============================================================

DROP TABLE IF EXISTS `membership_plans`;
CREATE TABLE `membership_plans` (
    `id`             BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `name`           VARCHAR(100)        NOT NULL,
    `duration_days`  SMALLINT UNSIGNED   NOT NULL,
    `price`          DECIMAL(10,2)       NOT NULL,
    `description`    TEXT                NULL DEFAULT NULL,
    `color`          VARCHAR(20)         NULL DEFAULT NULL,
    `sort_order`     INT                 NOT NULL DEFAULT 0,
    `is_active`      TINYINT(1)          NOT NULL DEFAULT 1,
    `created_at`     TIMESTAMP           NULL DEFAULT NULL,
    `updated_at`     TIMESTAMP           NULL DEFAULT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 4: trainers
-- Purpose: Gym trainers and staff records.
-- v2.1: Added optional unique user_id FK (ON DELETE SET NULL).
-- ============================================================

DROP TABLE IF EXISTS `trainers`;
CREATE TABLE `trainers` (
    `id`               BIGINT UNSIGNED                  NOT NULL AUTO_INCREMENT,
    `user_id`          BIGINT UNSIGNED                  NULL DEFAULT NULL,
    `name`             VARCHAR(100)                     NOT NULL,
    `email`            VARCHAR(150)                     NULL DEFAULT NULL,
    `phone`            VARCHAR(20)                      NOT NULL,
    `gender`           ENUM('male','female','other')    NOT NULL,
    `date_of_birth`    DATE                             NULL DEFAULT NULL,
    `specialization`   VARCHAR(100)                     NULL DEFAULT NULL,
    `bio`              TEXT                             NULL DEFAULT NULL,
    `address`          TEXT                             NULL DEFAULT NULL,
    `profile_photo`    VARCHAR(255)                     NULL DEFAULT NULL,
    `salary`           DECIMAL(10,2)                    NULL DEFAULT NULL,
    `joining_date`     DATE                             NOT NULL,
    `is_active`        TINYINT(1)                       NOT NULL DEFAULT 1,
    `created_at`       TIMESTAMP                        NULL DEFAULT NULL,
    `updated_at`       TIMESTAMP                        NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `trainers_user_id_unique` (`user_id`),
    CONSTRAINT `trainers_user_id_foreign`
        FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 5: members
-- Purpose: Core entity — gym member records with full profile.
-- v2.1: Added code (UNIQUE) and user_id FK (ON DELETE SET NULL).
-- Uses soft deletes to preserve historical data.
-- ============================================================

DROP TABLE IF EXISTS `members`;
CREATE TABLE `members` (
    `id`                       BIGINT UNSIGNED                                      NOT NULL AUTO_INCREMENT,
    `code`                     VARCHAR(20)                                          NOT NULL,
    `user_id`                  BIGINT UNSIGNED                                      NULL DEFAULT NULL,
    `trainer_id`               BIGINT UNSIGNED                                      NULL DEFAULT NULL,
    `name`                     VARCHAR(100)                                         NOT NULL,
    `email`                    VARCHAR(150)                                         NULL DEFAULT NULL,
    `phone`                    VARCHAR(20)                                          NOT NULL,
    `date_of_birth`            DATE                                                 NULL DEFAULT NULL,
    `gender`                   ENUM('male','female','other')                        NOT NULL,
    `profile_photo`            VARCHAR(255)                                         NULL DEFAULT NULL,
    `address`                  TEXT                                                 NULL DEFAULT NULL,
    `emergency_contact_name`   VARCHAR(100)                                         NULL DEFAULT NULL,
    `emergency_contact_phone`  VARCHAR(20)                                          NULL DEFAULT NULL,
    `medical_notes`            TEXT                                                 NULL DEFAULT NULL,
    `height`                   DECIMAL(5,2)                                         NULL DEFAULT NULL,
    `weight`                   DECIMAL(5,2)                                         NULL DEFAULT NULL,
    `blood_group`              VARCHAR(10)                                          NULL DEFAULT NULL,
    `joining_date`             DATE                                                 NOT NULL,
    `status`                   ENUM('active','expired','expiring_soon','suspended') NOT NULL DEFAULT 'active',
    `created_at`               TIMESTAMP                                            NULL DEFAULT NULL,
    `updated_at`               TIMESTAMP                                            NULL DEFAULT NULL,
    `deleted_at`               TIMESTAMP                                            NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `members_code_unique`    (`code`),
    UNIQUE KEY `members_user_id_unique` (`user_id`),
    KEY `members_trainer_id_index`      (`trainer_id`),
    KEY `members_status_index`          (`status`),
    KEY `members_phone_index`           (`phone`),
    CONSTRAINT `members_trainer_id_foreign`
        FOREIGN KEY (`trainer_id`)
        REFERENCES `trainers` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT `members_user_id_foreign`
        FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 6: member_memberships
-- Purpose: Each row = one membership period for a member.
-- ============================================================

DROP TABLE IF EXISTS `member_memberships`;
CREATE TABLE `member_memberships` (
    `id`                  BIGINT UNSIGNED                                      NOT NULL AUTO_INCREMENT,
    `member_id`           BIGINT UNSIGNED                                      NOT NULL,
    `membership_plan_id`  BIGINT UNSIGNED                                      NOT NULL,
    `start_date`          DATE                                                 NOT NULL,
    `end_date`            DATE                                                 NOT NULL,
    `total_amount`        DECIMAL(10,2)                                        NOT NULL,
    `paid_amount`         DECIMAL(10,2)                                        NOT NULL DEFAULT 0.00,
    `remaining_amount`    DECIMAL(10,2)                                        NOT NULL DEFAULT 0.00,
    `status`              ENUM('active','expired','expiring_soon','suspended') NOT NULL DEFAULT 'active',
    `notes`               TEXT                                                 NULL DEFAULT NULL,
    `renewed_at`          TIMESTAMP                                            NULL DEFAULT NULL,
    `created_at`          TIMESTAMP                                            NULL DEFAULT NULL,
    `updated_at`          TIMESTAMP                                            NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `mm_member_id_index`  (`member_id`),
    KEY `mm_plan_id_index`    (`membership_plan_id`),
    KEY `mm_status_index`     (`status`),
    KEY `mm_end_date_index`   (`end_date`),
    CONSTRAINT `mm_member_id_foreign`
        FOREIGN KEY (`member_id`)
        REFERENCES `members` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `mm_membership_plan_id_foreign`
        FOREIGN KEY (`membership_plan_id`)
        REFERENCES `membership_plans` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 7: attendances
-- Purpose: Daily check-in records per member.
-- ============================================================

DROP TABLE IF EXISTS `attendances`;
CREATE TABLE `attendances` (
    `id`              BIGINT UNSIGNED              NOT NULL AUTO_INCREMENT,
    `member_id`       BIGINT UNSIGNED              NOT NULL,
    `date`            DATE                         NOT NULL,
    `check_in_time`   TIME                         NULL DEFAULT NULL,
    `check_out_time`  TIME                         NULL DEFAULT NULL,
    `status`          ENUM('present','absent')     NOT NULL DEFAULT 'present',
    `created_at`      TIMESTAMP                    NULL DEFAULT NULL,
    `updated_at`      TIMESTAMP                    NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `attendances_member_date_unique` (`member_id`, `date`),
    KEY `attendances_date_index` (`date`),
    CONSTRAINT `attendances_member_id_foreign`
        FOREIGN KEY (`member_id`)
        REFERENCES `members` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 8: fee_payments
-- Purpose: Payment transaction records per membership period.
-- ============================================================

DROP TABLE IF EXISTS `fee_payments`;
CREATE TABLE `fee_payments` (
    `id`                    BIGINT UNSIGNED                                              NOT NULL AUTO_INCREMENT,
    `member_id`             BIGINT UNSIGNED                                              NOT NULL,
    `member_membership_id`  BIGINT UNSIGNED                                              NOT NULL,
    `amount_paid`           DECIMAL(10,2)                                                NOT NULL,
    `payment_date`          DATE                                                         NOT NULL,
    `due_date`              DATE                                                         NULL DEFAULT NULL,
    `payment_method`        ENUM('cash','bank_transfer','easypaisa','jazzcash','card')   NOT NULL DEFAULT 'cash',
    `receipt_number`        VARCHAR(50)                                                  NULL DEFAULT NULL,
    `notes`                 TEXT                                                         NULL DEFAULT NULL,
    `created_at`            TIMESTAMP                                                    NULL DEFAULT NULL,
    `updated_at`            TIMESTAMP                                                    NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `fp_receipt_unique`       (`receipt_number`),
    KEY `fp_member_id_index`             (`member_id`),
    KEY `fp_membership_id_index`         (`member_membership_id`),
    KEY `fp_payment_date_index`          (`payment_date`),
    CONSTRAINT `fp_member_id_foreign`
        FOREIGN KEY (`member_id`)
        REFERENCES `members` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fp_member_membership_id_foreign`
        FOREIGN KEY (`member_membership_id`)
        REFERENCES `member_memberships` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 9: expense_categories
-- Purpose: Reference lookup for expense types.
-- ============================================================

DROP TABLE IF EXISTS `expense_categories`;
CREATE TABLE `expense_categories` (
    `id`          BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `name`        VARCHAR(100)        NOT NULL,
    `created_at`  TIMESTAMP           NULL DEFAULT NULL,
    `updated_at`  TIMESTAMP           NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `expense_categories_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 10: expenses
-- Purpose: Gym operational cost records by category.
-- ============================================================

DROP TABLE IF EXISTS `expenses`;
CREATE TABLE `expenses` (
    `id`                   BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `expense_category_id`  BIGINT UNSIGNED     NOT NULL,
    `title`                VARCHAR(150)        NOT NULL,
    `amount`               DECIMAL(10,2)       NOT NULL,
    `expense_date`         DATE                NOT NULL,
    `paid_to`              VARCHAR(150)        NULL DEFAULT NULL,
    `receipt_image`        VARCHAR(255)        NULL DEFAULT NULL,
    `notes`                TEXT                NULL DEFAULT NULL,
    `created_at`           TIMESTAMP           NULL DEFAULT NULL,
    `updated_at`           TIMESTAMP           NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `expenses_category_id_index` (`expense_category_id`),
    KEY `expenses_date_index`        (`expense_date`),
    CONSTRAINT `expenses_expense_category_id_foreign`
        FOREIGN KEY (`expense_category_id`)
        REFERENCES `expense_categories` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 11: notifications
-- Purpose: In-app alerts using polymorphic morph targets.
-- ============================================================

DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
    `id`               BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `type`             VARCHAR(100)        NOT NULL,
    `notifiable_type`  VARCHAR(100)        NOT NULL,
    `notifiable_id`    BIGINT UNSIGNED     NOT NULL,
    `title`            VARCHAR(150)        NOT NULL,
    `message`          TEXT                NOT NULL,
    `is_read`          TINYINT(1)          NOT NULL DEFAULT 0,
    `read_at`          TIMESTAMP           NULL DEFAULT NULL,
    `created_at`       TIMESTAMP           NULL DEFAULT NULL,
    `updated_at`       TIMESTAMP           NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `notif_morph_index`    (`notifiable_type`, `notifiable_id`),
    KEY `notif_is_read_index`  (`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 12: activity_logs
-- Purpose: Full audit trail of CRUD actions.
-- ============================================================

DROP TABLE IF EXISTS `activity_logs`;
CREATE TABLE `activity_logs` (
    `id`            BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `user_id`       BIGINT UNSIGNED     NOT NULL,
    `action`        VARCHAR(100)        NOT NULL,
    `description`   TEXT                NOT NULL,
    `subject_type`  VARCHAR(100)        NULL DEFAULT NULL,
    `subject_id`    BIGINT UNSIGNED     NULL DEFAULT NULL,
    `ip_address`    VARCHAR(45)         NULL DEFAULT NULL,
    `user_agent`    TEXT                NULL DEFAULT NULL,
    `created_at`    TIMESTAMP           NULL DEFAULT NULL,
    `updated_at`    TIMESTAMP           NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `al_user_id_index`    (`user_id`),
    KEY `al_action_index`     (`action`),
    KEY `al_subject_index`    (`subject_type`, `subject_id`),
    KEY `al_created_at_index` (`created_at`),
    CONSTRAINT `activity_logs_user_id_foreign`
        FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 13: password_reset_tokens
-- Purpose: Laravel password reset tokens for owner/staff accounts.
-- ============================================================

DROP TABLE IF EXISTS `password_reset_tokens`;
CREATE TABLE `password_reset_tokens` (
    `email`       VARCHAR(255) NOT NULL,
    `token`       VARCHAR(255) NOT NULL,
    `created_at`  TIMESTAMP    NULL DEFAULT NULL,
    PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 14: user_permissions
-- Purpose: Action-level RBAC permission grants per user.
-- ============================================================

DROP TABLE IF EXISTS `user_permissions`;
CREATE TABLE `user_permissions` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`     BIGINT UNSIGNED NOT NULL,
    `permission`  VARCHAR(50)     NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `user_permissions_user_id_permission_unique` (`user_id`, `permission`),
    CONSTRAINT `user_permissions_user_id_foreign`
        FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 15: member_code_sequences
-- Purpose: Atomic sequence counter for sequential MEM-XXXX codes.
-- ============================================================

DROP TABLE IF EXISTS `member_code_sequences`;
CREATE TABLE `member_code_sequences` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `last_value`  BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`  TIMESTAMP       NULL DEFAULT NULL,
    `updated_at`  TIMESTAMP       NULL DEFAULT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 16: member_workout_plans
-- Purpose: Member-wise prescribed workout plans.
-- ============================================================

DROP TABLE IF EXISTS `member_workout_plans`;
CREATE TABLE `member_workout_plans` (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_id`     BIGINT UNSIGNED NOT NULL,
    `created_by`    BIGINT UNSIGNED NULL DEFAULT NULL,
    `plan_name`     VARCHAR(150)    NOT NULL,
    `fitness_goal`  VARCHAR(50)     NOT NULL DEFAULT 'General Fitness',
    `start_date`    DATE            NOT NULL,
    `end_date`      DATE            NULL DEFAULT NULL,
    `status`        VARCHAR(20)     NOT NULL DEFAULT 'active',
    `notes`         TEXT            NULL DEFAULT NULL,
    `created_at`    TIMESTAMP       NULL DEFAULT NULL,
    `updated_at`    TIMESTAMP       NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `member_workout_plans_member_id_foreign` (`member_id`),
    KEY `member_workout_plans_created_by_foreign` (`created_by`),
    CONSTRAINT `member_workout_plans_member_id_foreign`
        FOREIGN KEY (`member_id`)
        REFERENCES `members` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `member_workout_plans_created_by_foreign`
        FOREIGN KEY (`created_by`)
        REFERENCES `users` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 17: member_workout_exercises
-- Purpose: Exercise items within a member workout plan.
-- ============================================================

DROP TABLE IF EXISTS `member_workout_exercises`;
CREATE TABLE `member_workout_exercises` (
    `id`                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_workout_plan_id`  BIGINT UNSIGNED NOT NULL,
    `exercise_name`           VARCHAR(150)    NOT NULL,
    `target_muscle_group`     VARCHAR(50)     NOT NULL,
    `sets`                    INT UNSIGNED    NOT NULL DEFAULT 3,
    `reps`                    VARCHAR(50)     NOT NULL DEFAULT '10',
    `rest_interval`           INT UNSIGNED    NULL DEFAULT NULL,
    `order_index`             INT UNSIGNED    NOT NULL DEFAULT 0,
    `created_at`              TIMESTAMP       NULL DEFAULT NULL,
    `updated_at`              TIMESTAMP       NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `member_workout_exercises_member_workout_plan_id_foreign` (`member_workout_plan_id`),
    CONSTRAINT `member_workout_exercises_member_workout_plan_id_foreign`
        FOREIGN KEY (`member_workout_plan_id`)
        REFERENCES `member_workout_plans` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 18: member_diet_plans
-- Purpose: Member-wise nutrition & diet plans.
-- ============================================================

DROP TABLE IF EXISTS `member_diet_plans`;
CREATE TABLE `member_diet_plans` (
    `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_id`        BIGINT UNSIGNED NOT NULL,
    `created_by`       BIGINT UNSIGNED NULL DEFAULT NULL,
    `plan_name`        VARCHAR(150)    NOT NULL,
    `fitness_goal`     VARCHAR(50)     NOT NULL DEFAULT 'General Fitness',
    `target_calories`  INT UNSIGNED    NULL DEFAULT NULL,
    `protein_grams`    INT UNSIGNED    NULL DEFAULT NULL,
    `carbs_grams`      INT UNSIGNED    NULL DEFAULT NULL,
    `fat_grams`        INT UNSIGNED    NULL DEFAULT NULL,
    `start_date`       DATE            NOT NULL,
    `end_date`         DATE            NULL DEFAULT NULL,
    `status`           VARCHAR(20)     NOT NULL DEFAULT 'active',
    `notes`            TEXT            NULL DEFAULT NULL,
    `created_at`       TIMESTAMP       NULL DEFAULT NULL,
    `updated_at`       TIMESTAMP       NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `member_diet_plans_member_id_foreign` (`member_id`),
    KEY `member_diet_plans_created_by_foreign` (`created_by`),
    CONSTRAINT `member_diet_plans_member_id_foreign`
        FOREIGN KEY (`member_id`)
        REFERENCES `members` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `member_diet_plans_created_by_foreign`
        FOREIGN KEY (`created_by`)
        REFERENCES `users` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 19: member_diet_meals
-- Purpose: Scheduled meal items within a member diet plan.
-- ============================================================

DROP TABLE IF EXISTS `member_diet_meals`;
CREATE TABLE `member_diet_meals` (
    `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_diet_plan_id`  BIGINT UNSIGNED NOT NULL,
    `meal_name`            VARCHAR(100)    NOT NULL,
    `timing`               VARCHAR(50)     NULL DEFAULT NULL,
    `food_items`           TEXT            NULL DEFAULT NULL,
    `portion_size`         VARCHAR(150)    NULL DEFAULT NULL,
    `calories`             INT UNSIGNED    NULL DEFAULT NULL,
    `protein_grams`        INT UNSIGNED    NULL DEFAULT NULL,
    `carbs_grams`          INT UNSIGNED    NULL DEFAULT NULL,
    `fat_grams`            INT UNSIGNED    NULL DEFAULT NULL,
    `order_index`          INT UNSIGNED    NOT NULL DEFAULT 0,
    `created_at`           TIMESTAMP       NULL DEFAULT NULL,
    `updated_at`           TIMESTAMP       NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `member_diet_meals_member_diet_plan_id_foreign` (`member_diet_plan_id`),
    CONSTRAINT `member_diet_meals_member_diet_plan_id_foreign`
        FOREIGN KEY (`member_diet_plan_id`)
        REFERENCES `member_diet_plans` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 20: synced_mutations
-- Purpose: Idempotency ledger for offline fee_payment_create sync.
-- ============================================================

DROP TABLE IF EXISTS `synced_mutations`;
CREATE TABLE `synced_mutations` (
    `mutation_id`  CHAR(36)        NOT NULL,
    `user_id`      BIGINT UNSIGNED NULL DEFAULT NULL,
    `action_type`  VARCHAR(50)     NOT NULL,
    `created_at`   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`mutation_id`),
    KEY `synced_mutations_user_id_foreign` (`user_id`),
    CONSTRAINT `synced_mutations_user_id_foreign`
        FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE 21: migrations
-- Purpose: Laravel migration history tracking (batches 1-6).
-- ============================================================

DROP TABLE IF EXISTS `migrations`;
CREATE TABLE `migrations` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration`  VARCHAR(255) NOT NULL,
    `batch`      INT          NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- RE-ENABLE FOREIGN KEY CHECKS
-- ============================================================

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- SEED DATA: Default Expense Categories
-- ============================================================

INSERT INTO `expense_categories` (`name`, `created_at`, `updated_at`) VALUES
('Rent',          NOW(), NOW()),
('Utilities',     NOW(), NOW()),
('Salaries',      NOW(), NOW()),
('Equipment',     NOW(), NOW()),
('Maintenance',   NOW(), NOW()),
('Miscellaneous', NOW(), NOW());

-- ============================================================
-- SEED DATA: Default Membership Plans
-- color: green palette aligned with WarmUp brand (#22C55E family)
-- ============================================================

INSERT INTO `membership_plans` (`name`, `duration_days`, `price`, `description`, `color`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES
('Monthly',     30,  3000.00,  '1 Month Membership Plan',   '#22C55E', 1, 1, NOW(), NOW()),
('Quarterly',   90,  8000.00,  '3 Months Membership Plan',  '#16A34A', 2, 1, NOW(), NOW()),
('Half Yearly', 180, 14000.00, '6 Months Membership Plan',  '#15803D', 3, 1, NOW(), NOW()),
('Yearly',      365, 25000.00, '12 Months Membership Plan', '#166534', 4, 1, NOW(), NOW());

-- ============================================================
-- SEED DATA: Default Gym Settings (single generic row)
-- ============================================================

INSERT INTO `gym_settings` (
    `gym_name`, `primary_color`, `secondary_color`, `owner_name`,
    `country`, `city`, `currency`, `currency_symbol`, `timezone`,
    `language`, `theme`, `date_format`, `time_format`,
    `created_at`, `updated_at`
) VALUES (
    'WarmUp Gym', '#22C55E', '#16A34A', 'Gym Owner',
    'Pakistan', 'Karachi', 'PKR', 'Rs', 'Asia/Karachi',
    'en', 'light', 'd/m/Y', '12h',
    NOW(), NOW()
);

-- ============================================================
-- SEED DATA: Member Code Sequence Counter (fresh initial state)
-- ============================================================

INSERT INTO `member_code_sequences` (`last_value`, `created_at`, `updated_at`) VALUES
(0, NOW(), NOW());

-- ============================================================
-- SEED DATA: Executed Laravel Migrations (Batches 1-6)
-- ============================================================

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES
(1,  '2025_01_01_000001_create_users_table',                        1),
(2,  '2025_01_01_000002_create_gym_settings_table',                 1),
(3,  '2025_01_01_000003_create_membership_plans_table',             1),
(4,  '2025_01_01_000004_create_trainers_table',                     1),
(5,  '2025_01_01_000005_create_members_table',                      1),
(6,  '2025_01_01_000006_create_member_memberships_table',           1),
(7,  '2025_01_01_000007_create_attendances_table',                  1),
(8,  '2025_01_01_000008_create_fee_payments_table',                 1),
(9,  '2025_01_01_000009_create_expense_categories_table',           1),
(10, '2025_01_01_000010_create_expenses_table',                     1),
(11, '2025_01_01_000011_create_notifications_table',                1),
(12, '2025_01_01_000012_create_activity_logs_table',                1),
(13, '2026_08_10_110337_create_password_reset_tokens_table',        2),
(14, '2026_08_24_000001_add_branding_colors_to_gym_settings',       3),
(15, '2026_08_24_000002_add_brand_split_position_to_gym_settings',  4),
(16, '2026_11_07_000001_add_role_to_users_table',                   5),
(17, '2026_11_07_000002_create_user_permissions_table',             5),
(18, '2026_11_07_000003_add_code_to_members_table',                 5),
(19, '2026_11_07_000004_create_member_code_sequences_table',        5),
(20, '2026_11_07_000005_add_user_id_to_members_and_trainers',       5),
(21, '2026_11_16_000001_create_member_workout_plans_tables',        6),
(22, '2026_11_16_000002_create_member_diet_plans_tables',           6),
(23, '2026_11_17_000001_create_synced_mutations_table',             6);

-- ============================================================
-- End of warmup.sql
-- WarmUp — Gym Management System v2.1-FINAL
-- ============================================================

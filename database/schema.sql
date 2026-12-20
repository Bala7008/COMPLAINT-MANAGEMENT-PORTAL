-- ============================================================================
-- College Complaint Management Portal
-- Database Schema (MySQL 8.0+ / InnoDB / utf8mb4)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `complaint_portal`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `complaint_portal`;

-- Disable FK checks during clean rebuild
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `complaint_attachments`;
DROP TABLE IF EXISTS `complaint_comments`;
DROP TABLE IF EXISTS `complaint_status_history`;
DROP TABLE IF EXISTS `complaint_assignments`;
DROP TABLE IF EXISTS `complaints`;
DROP TABLE IF EXISTS `complaint_categories`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `roles`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. roles
-- ----------------------------------------------------------------------------
CREATE TABLE `roles` (
    `id`          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`        VARCHAR(30)      NOT NULL,
    `label`       VARCHAR(60)      NOT NULL,
    `description` VARCHAR(255)     NOT NULL,
    `created_at`  TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_roles_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. users
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
    `id`             INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `role_id`        TINYINT UNSIGNED NOT NULL,
    `full_name`      VARCHAR(120)     NOT NULL,
    `email`          VARCHAR(150)     NOT NULL,
    `password_hash`  VARCHAR(255)     NOT NULL,
    `roll_or_emp_id` VARCHAR(40)      NULL,
    `department`     VARCHAR(100)     NOT NULL,
    `phone`          VARCHAR(20)      NULL,
    `year_of_study`  TINYINT UNSIGNED NULL,
    `designation`    VARCHAR(100)     NULL,
    `is_active`      TINYINT(1)       NOT NULL DEFAULT 1,
    `last_login_at`  DATETIME         NULL,
    `created_at`     TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    UNIQUE KEY `uq_users_roll_emp_id` (`roll_or_emp_id`),
    KEY `idx_users_role_active` (`role_id`, `is_active`),
    KEY `idx_users_department` (`department`),
    CONSTRAINT `fk_users_role`
        FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. complaint_categories
-- ----------------------------------------------------------------------------
CREATE TABLE `complaint_categories` (
    `id`          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`        VARCHAR(100)      NOT NULL,
    `slug`        VARCHAR(120)      NOT NULL,
    `description` VARCHAR(255)      NOT NULL,
    `icon`        VARCHAR(60)       NOT NULL DEFAULT 'bi-folder',
    `sla_hours`   SMALLINT UNSIGNED NOT NULL DEFAULT 72,
    `is_active`   TINYINT(1)        NOT NULL DEFAULT 1,
    `created_at`  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_categories_name` (`name`),
    UNIQUE KEY `uq_categories_slug` (`slug`),
    KEY `idx_categories_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. complaints
-- ----------------------------------------------------------------------------
CREATE TABLE `complaints` (
    `id`               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    `reference_number` VARCHAR(30)       NOT NULL,
    `student_id`       INT UNSIGNED      NOT NULL,
    `category_id`      SMALLINT UNSIGNED NOT NULL,
    `subject`          VARCHAR(180)      NOT NULL,
    `description`      TEXT              NOT NULL,
    `location`         VARCHAR(150)      NULL,
    `priority`         ENUM('Low','Medium','High','Urgent') NOT NULL DEFAULT 'Medium',
    `status`           ENUM(
                           'Submitted',
                           'Under Review',
                           'Assigned',
                           'In Progress',
                           'Resolved',
                           'Rejected',
                           'Reopened'
                       ) NOT NULL DEFAULT 'Submitted',
    `is_anonymous`     TINYINT(1)        NOT NULL DEFAULT 0,
    `resolution_notes` TEXT              NULL,
    `resolved_by`      INT UNSIGNED      NULL,
    `resolved_at`      DATETIME          NULL,
    `created_at`       TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`       TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_complaints_reference` (`reference_number`),
    KEY `idx_complaints_student` (`student_id`),
    KEY `idx_complaints_category` (`category_id`),
    KEY `idx_complaints_status` (`status`),
    KEY `idx_complaints_priority` (`priority`),
    KEY `idx_complaints_created_at` (`created_at`),
    KEY `idx_complaints_status_created` (`status`, `created_at`),
    KEY `idx_complaints_resolved_by` (`resolved_by`),
    FULLTEXT KEY `ft_complaints_search` (`subject`, `description`, `location`),
    CONSTRAINT `fk_complaints_student`
        FOREIGN KEY (`student_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `fk_complaints_category`
        FOREIGN KEY (`category_id`) REFERENCES `complaint_categories` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `fk_complaints_resolved_by`
        FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. complaint_assignments
-- ----------------------------------------------------------------------------
CREATE TABLE `complaint_assignments` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `complaint_id`    INT UNSIGNED NOT NULL,
    `staff_id`        INT UNSIGNED NOT NULL,
    `assigned_by`     INT UNSIGNED NOT NULL,
    `assignment_note` VARCHAR(500) NULL,
    `is_current`      TINYINT(1)   NOT NULL DEFAULT 1,
    `assigned_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_assignments_complaint_current` (`complaint_id`, `is_current`),
    KEY `idx_assignments_staff_current` (`staff_id`, `is_current`),
    KEY `idx_assignments_assigned_by` (`assigned_by`),
    CONSTRAINT `fk_assignments_complaint`
        FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_assignments_staff`
        FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `fk_assignments_by`
        FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. complaint_status_history
-- ----------------------------------------------------------------------------
CREATE TABLE `complaint_status_history` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `complaint_id` INT UNSIGNED NOT NULL,
    `old_status`   ENUM(
                       'Submitted',
                       'Under Review',
                       'Assigned',
                       'In Progress',
                       'Resolved',
                       'Rejected',
                       'Reopened'
                   ) NULL,
    `new_status`   ENUM(
                       'Submitted',
                       'Under Review',
                       'Assigned',
                       'In Progress',
                       'Resolved',
                       'Rejected',
                       'Reopened'
                   ) NOT NULL,
    `changed_by`   INT UNSIGNED NOT NULL,
    `remarks`      TEXT         NULL,
    `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_status_history_complaint_time` (`complaint_id`, `created_at`),
    KEY `idx_status_history_changed_by` (`changed_by`),
    KEY `idx_status_history_new_status` (`new_status`),
    CONSTRAINT `fk_status_history_complaint`
        FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_status_history_user`
        FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. complaint_comments
-- ----------------------------------------------------------------------------
CREATE TABLE `complaint_comments` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `complaint_id` INT UNSIGNED NOT NULL,
    `user_id`      INT UNSIGNED NOT NULL,
    `comment`      TEXT         NOT NULL,
    `is_internal`  TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_comments_complaint_time` (`complaint_id`, `created_at`),
    KEY `idx_comments_user` (`user_id`),
    CONSTRAINT `fk_comments_complaint`
        FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_comments_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. complaint_attachments
-- ----------------------------------------------------------------------------
CREATE TABLE `complaint_attachments` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `complaint_id`  INT UNSIGNED NOT NULL,
    `uploaded_by`   INT UNSIGNED NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `stored_name`   VARCHAR(100) NOT NULL,
    `file_path`     VARCHAR(255) NOT NULL,
    `mime_type`     VARCHAR(120) NOT NULL,
    `file_size`     INT UNSIGNED NOT NULL,
    `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_attachments_stored_name` (`stored_name`),
    KEY `idx_attachments_complaint` (`complaint_id`),
    KEY `idx_attachments_uploaded_by` (`uploaded_by`),
    CONSTRAINT `fk_attachments_complaint`
        FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_attachments_user`
        FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. notifications
-- ----------------------------------------------------------------------------
CREATE TABLE `notifications` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`      INT UNSIGNED NOT NULL,
    `complaint_id` INT UNSIGNED NULL,
    `title`        VARCHAR(160) NOT NULL,
    `message`      VARCHAR(500) NOT NULL,
    `type`         ENUM('info','success','warning','danger') NOT NULL DEFAULT 'info',
    `is_read`      TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`),
    KEY `idx_notifications_complaint` (`complaint_id`),
    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_notifications_complaint`
        FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

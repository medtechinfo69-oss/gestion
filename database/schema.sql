-- ============================================================================
-- Gestion des Dossiers - SCHEMA SQL UNIQUE (fusionne)
-- ============================================================================
-- Ce fichier regroupe l'ensemble du schema et des migrations du projet :
--   Anciennement : install.sql, migration_dl_resiliation.sql, optimize_indexes.sql
--   Fusionne en : database/schema.sql
--

-- ============================================================================
-- SECTION 1 : COEUR METIER
-- ============================================================================

-- ----------------------------------------------------------------------------
-- vendeur_groupes : groupes de vendeurs (filtrage performance admin)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `vendeur_groupes` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom`        VARCHAR(120) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_vendeur_groupes_nom` (`nom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- users : comptes de l'application (admin / superviseur / vendeur)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username`             VARCHAR(60)  NOT NULL,
    `password_hash`        VARCHAR(255) NOT NULL,
    `role`                 ENUM('admin','superviseur','vendeur','rh') NOT NULL DEFAULT 'vendeur',
    `nom_complet`          VARCHAR(150) NOT NULL,
    `email`                VARCHAR(190) NULL,
    `is_active`            TINYINT(1)   NOT NULL DEFAULT 1,
    `can_supervise`        TINYINT(1)   NOT NULL DEFAULT 0,
    `groupe_id`            INT UNSIGNED NULL DEFAULT NULL,
    `must_change_password` TINYINT(1)   NOT NULL DEFAULT 0,
    `last_password_change` DATETIME     NULL DEFAULT NULL,
    `failed_attempts`      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until`         DATETIME     NULL DEFAULT NULL,
    `last_login`           DATETIME     NULL DEFAULT NULL,
    `created_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role_nom` (`role`, `nom_complet`),
    KEY `idx_users_groupe` (`groupe_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- dossiers : dossiers d'assurance
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `dossiers` (
    `id`                                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `vendeur_id`                        INT UNSIGNED NOT NULL,
    `ta_origine`                        VARCHAR(255) NULL,
    `p_prod`                            VARCHAR(100) NULL,
    `date_vente`                        DATE NOT NULL,
    `civilite`                          ENUM('MR','MME','MLLE') NOT NULL,
    `nom`                               VARCHAR(150) NOT NULL,
    `prenom`                            VARCHAR(150) NOT NULL,
    `mail`                              VARCHAR(190) NULL,
    `telfix`                            VARCHAR(30)  NULL,
    `portable`                          VARCHAR(30)  NULL,
    `nombre_personnes`                  TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `date_naissance_assure`             VARCHAR(255) NULL,
    `age_assure_principal`              VARCHAR(100) NULL,
    `adresse`                           VARCHAR(255) NOT NULL,
    `cp`                                VARCHAR(10)  NOT NULL,
    `ville`                             VARCHAR(150) NOT NULL,
    `type_signature`                    VARCHAR(50)  NOT NULL,
    `ca_mois`                           DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `ca_annuel`                         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `date_effet`                        DATE NOT NULL,
    `date_injection`                    DATE NULL,
    `produit`                           VARCHAR(150) NOT NULL,
    `compagnie`                         VARCHAR(100) NOT NULL,
    `courrier`                          TEXT NULL,
    `date_courrier_supervision`         DATE NULL,
    `etat_dossier`                      ENUM('Dossier complet','Dossier incomplet') NOT NULL DEFAULT 'Dossier incomplet',
    `date_dossier_complet`              DATE NULL,
    `etat_contrat`                      ENUM('Actif','Renonciation','Résiliation infra-annuelle','Résiliation à échéance','Radié pour non-paiement','Sans effet qualite','Sans effet mutuelle','CSS') NOT NULL DEFAULT 'Actif',
    `date_etat_contrat_supervision`     DATE NULL,
    `controle_qualite`                  ENUM('OK','Moyen','KO') NULL DEFAULT NULL,
    `date_controle_qualite_supervision` DATE NULL,
    `date_contrat_non_actif`            DATE NULL,
    `commentaire`                       TEXT NULL,
    `motif_annulation`                  VARCHAR(255) NULL,
    `mutuelle_a_resilier`               VARCHAR(255) NULL,
    `date_resiliation`                  DATE NULL,
    `type_resiliation`                  VARCHAR(100) NULL,
    `dl_resiliation`                    DATE NULL,
    `created_by`                        INT UNSIGNED NOT NULL,
    `updated_by`                        INT UNSIGNED NULL,
    `created_at`                        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`                        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_dossiers_portable` (`portable`),
    KEY `idx_dossiers_vendeur` (`vendeur_id`),
    KEY `idx_dossiers_etat` (`etat_dossier`),
    KEY `idx_dossiers_etat_vente` (`etat_contrat`, `date_vente`),
    KEY `idx_dossiers_date_vente` (`date_vente`),
    KEY `idx_dossiers_compagnie` (`compagnie`),
    KEY `idx_dossiers_ville` (`ville`),
    KEY `idx_dossiers_nom` (`nom`,`prenom`),
    CONSTRAINT `fk_dossiers_vendeur`    FOREIGN KEY (`vendeur_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_dossiers_created_by` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_dossiers_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- CARACTERISTIQUES
--   * Compatible XAMPP / localhost ET hebergement mutualise (InfinityFree).
--   * Aucune commande CREATE DATABASE / CREATE USER / GRANT / USE.
--     => Selectionnez D'ABORD votre base dans phpMyAdmin, PUIS importez.
--   * NON destructif : CREATE TABLE IF NOT EXISTS + INSERT IGNORE.
--   * Idempotent : importable plusieurs fois sans erreur.
--   * ALTER TABLE de migration : idepotents ("Duplicate column name" tolere).
--
-- IMPORT (phpMyAdmin)
--   1. Cliquez sur votre base de donnees (colonne de gauche).
--   2. Onglet "Importer" -> "Choisir un fichier" -> database/schema.sql
--   3. "Executer".
--
-- BASE DEJA EN PRODUCTION : ne supprime rien, ajoute seulement tables,
-- colonnes et index manquants.
--
-- COMPTES CREES : admin/Admin@2026, emma/rabia (superviseurs),
-- christine/helene/justine/laurence/nina (vendeurs).
--
-- SOMMAIRE : Sections 1-11 (voir fin de fichier).
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- dossier_historique : tracabilite des modifications d'un dossier
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `dossier_historique` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `dossier_id`      INT UNSIGNED NOT NULL,
    `user_id`         INT UNSIGNED NULL,
    `action`          VARCHAR(50) NOT NULL,
    `champ`           VARCHAR(100) NULL,
    `ancienne_valeur` TEXT NULL,
    `nouvelle_valeur` TEXT NULL,
    `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_hist_dossier` (`dossier_id`),
    KEY `idx_hist_dossier_date` (`dossier_id`, `created_at`),
    KEY `idx_hist_created` (`created_at`),
    CONSTRAINT `fk_hist_dossier` FOREIGN KEY (`dossier_id`) REFERENCES `dossiers`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_hist_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- dossier_attachments : pieces jointes d'un dossier
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `dossier_attachments` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `dossier_id`   INT UNSIGNED NOT NULL,
    `nom_original` VARCHAR(255) NOT NULL,
    `nom_fichier`  VARCHAR(255) NOT NULL,
    `type_mime`    VARCHAR(100) NOT NULL,
    `taille`       INT UNSIGNED NOT NULL,
    `uploaded_by`  INT UNSIGNED NOT NULL,
    `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_attach_fichier` (`nom_fichier`),
    KEY `idx_attach_dossier` (`dossier_id`),
    CONSTRAINT `fk_attach_dossier` FOREIGN KEY (`dossier_id`)  REFERENCES `dossiers`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_attach_user`    FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`id`)    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- dossier_trash : corbeille (copie complete du dossier supprime)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `dossier_trash` (
    `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `original_dossier_id` INT UNSIGNED NOT NULL,
    `dossier_data`       LONGTEXT NOT NULL,
    `attachments_data`   LONGTEXT NOT NULL,
    `historique_data`    LONGTEXT NOT NULL,
    `deleted_by`         INT UNSIGNED NOT NULL,
    `deleted_at`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_trash_deleted_at` (`deleted_at`),
    KEY `idx_trash_original_id` (`original_dossier_id`),
    CONSTRAINT `fk_trash_deleted_by` FOREIGN KEY (`deleted_by`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- origines : liste deroulante "origine" des dossiers
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `origines` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom`        VARCHAR(255) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_origines_nom` (`nom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 2 : ESPACE RH
-- ============================================================================

-- ----------------------------------------------------------------------------
-- employees
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `employees` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `employee_code` VARCHAR(100) NOT NULL,
    `full_name`     VARCHAR(150) NOT NULL,
    `nom`           VARCHAR(150) NOT NULL DEFAULT '',
    `prenom`        VARCHAR(150) NOT NULL DEFAULT '',
    `pseudo`        VARCHAR(100) NOT NULL DEFAULT '',
    `position`      VARCHAR(150) NOT NULL DEFAULT '',
    `department`    VARCHAR(150) NOT NULL DEFAULT '',
    `contract_type` VARCHAR(100) NOT NULL DEFAULT '',
    `hourly_rate`   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `status`        ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
    `start_date`    DATE NULL,
    `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_employees_code` (`employee_code`),
    KEY `idx_emp_name` (`full_name`),
    KEY `idx_emp_dept` (`department`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- salary_records : fiches de paie mensuelles (espace RH)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `salary_records` (
    `id`                        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `employee_id`               INT UNSIGNED NOT NULL,
    `month`                     TINYINT UNSIGNED NOT NULL,
    `year`                      SMALLINT UNSIGNED NOT NULL,
    `total_hours`               DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `hourly_rate_used`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `calculated_salary`         DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `normal_worked_days`        DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `unjustified_absence_days`  DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `unjustified_absence_hours` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `paid_days`                 DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `paid_hours`                DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `late_count`                INT UNSIGNED NOT NULL DEFAULT 0,
    `heures_sup`                DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `n_depart`                  INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`                DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`                DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_salary` (`employee_id`, `month`, `year`),
    KEY `idx_month_year` (`month`, `year`),
    CONSTRAINT `fk_salary_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 3 : PARAMETRES, SECURITE ET LIMITATIONS
-- ============================================================================

-- ----------------------------------------------------------------------------
-- settings
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key`   VARCHAR(100) NOT NULL,
    `setting_value` TEXT NOT NULL,
    `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- password_history
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_history` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`       INT UNSIGNED NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `changed_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pwdhist_user` (`user_id`, `changed_at`),
    CONSTRAINT `fk_pwdhist_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- rate_limits
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rate_limits` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `bucket`       VARCHAR(191) NOT NULL,
    `attempts`     INT UNSIGNED NOT NULL DEFAULT 0,
    `window_start` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_rate_bucket` (`bucket`),
    KEY `idx_rate_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- login_log
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_log` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username`   VARCHAR(60) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `ip_safe`    TINYINT(1) NOT NULL DEFAULT 0,
    `success`    TINYINT(1) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_login_username` (`username`),
    KEY `idx_login_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- user_permissions
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_permissions` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`          INT UNSIGNED NOT NULL,
    `permission_key`   VARCHAR(100) NOT NULL,
    `permission_value` LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    `granted_by`       INT UNSIGNED NULL,
    `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_permission` (`user_id`, `permission_key`),
    KEY `idx_perm_user` (`user_id`),
    CONSTRAINT `fk_perm_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- security_settings
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `security_settings` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key`   VARCHAR(100) NOT NULL,
    `setting_value` TEXT NOT NULL,
    `setting_type`  ENUM('boolean','integer','string','json') DEFAULT 'string',
    `description`   VARCHAR(255) NULL,
    `updated_by`    INT UNSIGNED NULL,
    `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_secset_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 4 : SUPERVISION DES SESSIONS SUPERVISEURS
-- ============================================================================

-- ----------------------------------------------------------------------------
-- superviseur_sessions
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `superviseur_sessions` (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`       INT UNSIGNED NOT NULL,
    `username`      VARCHAR(100) NOT NULL DEFAULT '',
    `ip_address`    VARCHAR(45)  NOT NULL DEFAULT '',
    `user_agent`    VARCHAR(500) NOT NULL DEFAULT '',
    `status`        ENUM('pending','approved','denied') NOT NULL DEFAULT 'pending',
    `approved_by`   INT UNSIGNED NULL,
    `approved_at`   DATETIME NULL,
    `denial_reason` VARCHAR(255) NULL,
    `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `decided_by`    INT UNSIGNED NULL,
    `decided_at`    DATETIME NULL,
    `reason`        VARCHAR(255) NULL,
    PRIMARY KEY (`id`),
    KEY `idx_sup_sessions_status` (`status`, `created_at`),
    KEY `idx_sup_sessions_user` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- superviseur_approved_ips
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `superviseur_approved_ips` (
    `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`             INT UNSIGNED NOT NULL,
    `ip_address`          VARCHAR(45)  NOT NULL DEFAULT '',
    `user_agent`          VARCHAR(500) NOT NULL DEFAULT '',
    `label`               VARCHAR(150) NULL,
    `approved_by`         INT UNSIGNED NULL,
    `approved_at`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_used_at`        DATETIME NULL,
    `approved_by_user_id` INT UNSIGNED NULL,
    `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_user_ip` (`user_id`, `ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 5 : CHAT INTERNE ET NOTIFICATIONS
-- ============================================================================

-- ----------------------------------------------------------------------------
-- chat_groups : conversations de groupe
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `chat_groups` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom`        VARCHAR(120) NOT NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_nom` (`nom`),
    KEY `idx_creator` (`created_by`),
    CONSTRAINT `fk_chat_groups_creator` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_group_members` (
    `group_id` INT UNSIGNED NOT NULL,
    `user_id`  INT UNSIGNED NOT NULL,
    `added_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`group_id`, `user_id`),
    KEY `idx_chat_group_members_user` (`user_id`),
    CONSTRAINT `fk_chat_group_members_group` FOREIGN KEY (`group_id`) REFERENCES `chat_groups`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_chat_group_members_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_group_messages` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `group_id`   INT UNSIGNED NOT NULL,
    `sender_id`  INT UNSIGNED NOT NULL,
    `message`    TEXT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_chat_group_messages_group` (`group_id`, `id`),
    KEY `idx_chat_group_messages_sender` (`sender_id`),
    CONSTRAINT `fk_chat_group_messages_group` FOREIGN KEY (`group_id`) REFERENCES `chat_groups`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_chat_group_messages_sender` FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_group_reads` (
    `group_id`    INT UNSIGNED NOT NULL,
    `user_id`     INT UNSIGNED NOT NULL,
    `last_read_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`group_id`, `user_id`),
    CONSTRAINT `fk_chat_group_reads_group` FOREIGN KEY (`group_id`) REFERENCES `chat_groups`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_chat_group_reads_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- chat_messages
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `chat_messages` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sender_id`   INT UNSIGNED NOT NULL,
    `receiver_id` INT UNSIGNED NOT NULL,
    `message`     TEXT NOT NULL,
    `is_read`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_chat_pair`    (`sender_id`, `receiver_id`, `created_at`),
    KEY `idx_chat_unread`  (`receiver_id`, `is_read`),
    KEY `idx_chat_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- chat_presence
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `chat_presence` (
    `user_id`      INT UNSIGNED NOT NULL,
    `last_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- admin_notifications
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_notifications` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `actor_id`       INT UNSIGNED NULL,
    `actor_username` VARCHAR(60) NOT NULL DEFAULT '',
    `actor_role`     VARCHAR(20) NOT NULL DEFAULT 'superviseur',
    `target_role`    VARCHAR(20) NOT NULL DEFAULT 'admin',
    `target_user_id` INT UNSIGNED NULL,
    `action`         VARCHAR(30) NOT NULL,
    `entity`         VARCHAR(30) NOT NULL,
    `entity_id`      VARCHAR(60) NULL,
    `dossier_id`     INT UNSIGNED NULL,
    `vendeur_id`     INT UNSIGNED NULL,
    `title`          VARCHAR(255) NOT NULL,
    `detail`         TEXT NULL,
    `ip_address`     VARCHAR(45) NULL,
    `is_read`        TINYINT(1) NOT NULL DEFAULT 0,
    `read_by`        INT UNSIGNED NULL,
    `read_at`        DATETIME NULL,
    `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notif_unread` (`is_read`, `created_at`),
    KEY `idx_notif_actor`  (`actor_id`, `created_at`),
    KEY `idx_notif_entity` (`entity`, `created_at`),
    KEY `idx_notif_audience` (`target_role`, `target_user_id`, `is_read`, `created_at`),
    KEY `idx_notif_created` (`created_at`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 6 : EXPORTS SECURISES PAR E-MAIL
-- ============================================================================

-- ----------------------------------------------------------------------------
-- secure_downloads
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `secure_downloads` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `token`           VARCHAR(64)  NOT NULL,
    `code_hash`       VARCHAR(64)  NOT NULL,
    `filename`        VARCHAR(255) NOT NULL,
    `file_data`       LONGBLOB NOT NULL,
    `expires_at`      DATETIME NOT NULL,
    `max_attempts`    INT UNSIGNED DEFAULT 5,
    `attempts`        INT UNSIGNED DEFAULT 0,
    `last_attempt_at` DATETIME NULL,
    `used_at`         DATETIME NULL,
    `used_ip`         VARCHAR(45) NULL,
    `created_by`      INT UNSIGNED DEFAULT 0,
    `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_secure_token` (`token`),
    KEY `idx_secure_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- dossier_relances : relances / suivis sur un dossier
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `dossier_relances` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `dossier_id`  INT UNSIGNED NOT NULL,
    `user_id`     INT UNSIGNED NULL,
    `type`        VARCHAR(50)   NOT NULL DEFAULT 'Relance',
    `due_date`    DATE NULL,
    `message`     TEXT NULL,
    `status`      VARCHAR(20)   NOT NULL DEFAULT 'open',
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_relance_dossier` (`dossier_id`),
    KEY `idx_relance_status` (`status`),
    CONSTRAINT `fk_relance_dossier` FOREIGN KEY (`dossier_id`) REFERENCES `dossiers`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_relance_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- tz_migration_log : suivi des migrations de fuseau horaire appliquees
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tz_migration_log` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration`   VARCHAR(64)   NOT NULL,
    `completed`   TINYINT(1)    NOT NULL DEFAULT 0,
    `applied_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tz_migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 7 : JOURNALISATION ET TABLEAU DE BORD DE SECURITE
-- ============================================================================

-- ----------------------------------------------------------------------------
-- security_alerts
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `security_alerts` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`     INT UNSIGNED DEFAULT 0,
    `user_name`   VARCHAR(150) NOT NULL DEFAULT '',
    `user_email`  VARCHAR(255) NOT NULL DEFAULT '',
    `alert_type`  VARCHAR(50)  NOT NULL,
    `description` TEXT NULL,
    `page_url`    VARCHAR(500) NOT NULL DEFAULT '',
    `ip_address`  VARCHAR(45)  NOT NULL DEFAULT '',
    `user_agent`  VARCHAR(500) NOT NULL DEFAULT '',
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_alert_type` (`alert_type`, `created_at`),
    KEY `idx_alert_user` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- security_audit_log
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `security_audit_log` (
    `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`              INT UNSIGNED DEFAULT 0,
    `username`             VARCHAR(100) NOT NULL DEFAULT '',
    `user_role`            ENUM('admin','superviseur','vendeur','rh') NOT NULL DEFAULT 'vendeur',
    `action_type`          ENUM('view','create','update','delete','export','download','login','logout','permission_denied','security_event') NOT NULL,
    `resource_type`        ENUM('dossier','employee','salary','attachment','user','setting','system','export','login') NOT NULL DEFAULT 'system',
    `resource_id`          VARCHAR(100) NULL,
    `resource_description` VARCHAR(500) NULL,
    `ip_address`           VARCHAR(45)  NOT NULL DEFAULT '',
    `user_agent`           VARCHAR(500) NOT NULL DEFAULT '',
    `request_method`       VARCHAR(10)  NOT NULL DEFAULT '',
    `request_url`          VARCHAR(500) NOT NULL DEFAULT '',
    `query_params`         TEXT NULL,
    `changes_made`         TEXT NULL,
    `access_granted`       TINYINT(1) DEFAULT 1,
    `denial_reason`        VARCHAR(255) NULL,
    `session_id`           VARCHAR(128) NULL,
    `created_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_user`   (`user_id`, `created_at`),
    KEY `idx_audit_action` (`action_type`, `created_at`),
    KEY `idx_audit_res`    (`resource_type`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- security_events
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `security_events` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_type`  ENUM('suspicious_activity','bulk_export','multiple_logins','permission_escalation_attempt','data_access_pattern','rate_limit_exceeded','security_alert') NOT NULL,
    `severity`    ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
    `user_id`     INT UNSIGNED DEFAULT 0,
    `username`    VARCHAR(100) NOT NULL DEFAULT '',
    `description` TEXT NOT NULL,
    `ip_address`  VARCHAR(45)  NOT NULL DEFAULT '',
    `user_agent`  VARCHAR(500) NOT NULL DEFAULT '',
    `metadata`    LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    `resolved`    TINYINT(1) DEFAULT 0,
    `resolved_by` INT UNSIGNED NULL,
    `resolved_at` DATETIME NULL,
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_event_type` (`event_type`, `created_at`),
    KEY `idx_event_sev`  (`severity`, `created_at`),
    KEY `idx_sec_events_date` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- security_blocks
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `security_blocks` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `block_type`   ENUM('user','ip','user_agent') NOT NULL,
    `block_value`  VARCHAR(255) NOT NULL,
    `reason`       VARCHAR(255) NOT NULL,
    `blocked_by`   INT UNSIGNED NULL,
    `expires_at`   DATETIME NULL,
    `is_permanent` TINYINT(1) DEFAULT 0,
    `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_block_type` (`block_type`, `block_value`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- data_access_log
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `data_access_log` (
    `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`            INT UNSIGNED DEFAULT 0,
    `username`           VARCHAR(100) NOT NULL DEFAULT '',
    `accessed_table`     VARCHAR(100) NOT NULL,
    `accessed_record_id` VARCHAR(100) NULL,
    `fields_accessed`    LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    `access_reason`      VARCHAR(255) NULL,
    `ip_address`         VARCHAR(45) NOT NULL DEFAULT '',
    `created_at`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_access_user`  (`user_id`, `created_at`),
    KEY `idx_access_table` (`accessed_table`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- login_attempts
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username`       VARCHAR(100) NOT NULL DEFAULT '',
    `ip_address`     VARCHAR(45)  NOT NULL DEFAULT '',
    `user_agent`     VARCHAR(500) NOT NULL DEFAULT '',
    `success`        TINYINT(1) DEFAULT 0,
    `failure_reason` VARCHAR(255) NULL,
    `location_info`  VARCHAR(255) NULL,
    `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_attempt_user` (`username`, `created_at`),
    KEY `idx_attempt_ip`   (`ip_address`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 8 : DONNEES INITIALES
-- INSERT IGNORE => une donnee deja presente n'est jamais ecrasee.
-- ============================================================================

-- ----------------------------------------------------------------------------
-- Origines des dossiers (liste deroulante)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `origines` (`nom`) VALUES
('Lead'),
('Fiche perso'),
('MMC 12'),
('MMC 25'),
('FID+2ans');

-- ----------------------------------------------------------------------------
-- Parametres generaux de l'application
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
('company_name',         'Gestion des Dossiers'),
('max_upload_mb',        '30'),
('password_min_length',  '12'),
('password_max_age_days','90'),
('password_history_count','5');

-- ----------------------------------------------------------------------------
-- Parametres du module de securite
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `security_settings` (`setting_key`, `setting_value`, `setting_type`, `description`) VALUES
('session_timeout',           '7200',  'integer', 'Timeout de session (secondes)'),
('max_login_attempts',        '5',     'integer', 'Tentatives de connexion max'),
('lockout_duration',          '900',   'integer', 'Duree de blocage (secondes)'),
('password_expiry_days',      '90',    'integer', 'Expiration mot de passe (jours)'),
('password_history_count',    '5',     'integer', 'Historique mots de passe'),
('rate_limit_window',         '900',   'integer', 'Fenetre de limitation (secondes)'),
('rate_limit_max_requests',   '100',   'integer', 'Requetes max par fenetre'),
('max_export_rows',           '10000', 'integer', 'Lignes max par export'),
('alert_on_bulk_export',      '1',     'boolean', 'Alerte lors d export en masse'),
('alert_on_multiple_logins',  '1',     'boolean', 'Detecter les connexions multiples'),
('log_security_events',       '1',     'boolean', 'Journaliser tous les evenements');

-- ----------------------------------------------------------------------------
-- Comptes initiaux
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `users`
    (`username`, `password_hash`, `role`, `nom_complet`, `email`, `is_active`, `must_change_password`)
VALUES
    ('admin', '$2y$10$H2hIEP1fxcRX/cxA.8.EJ.Yw.Z9MN8KIOdvi0ke8VQyAMGb0D.hGO', 'admin', 'Administrateur', 'mohamedaymensuuport@gmail.com', 1, 0);

INSERT IGNORE INTO `users`
    (`username`, `password_hash`, `role`, `nom_complet`, `email`, `is_active`, `must_change_password`)
VALUES
    ('emma',      '$2y$10$xx4/00jinAg5ZEa30M1R5us7.cfp0SxM/O4YQzmRzy2zvQ9pgC8GG', 'superviseur', 'Emma',      NULL, 1, 0),
    ('rabia',     '$2y$10$xx4/00jinAg5ZEa30M1R5us7.cfp0SxM/O4YQzmRzy2zvQ9pgC8GG', 'superviseur', 'Rabia',     NULL, 1, 0),
    ('christine', '$2y$10$xx4/00jinAg5ZEa30M1R5us7.cfp0SxM/O4YQzmRzy2zvQ9pgC8GG', 'vendeur', 'Christine', NULL, 1, 1),
    ('helene',    '$2y$10$xx4/00jinAg5ZEa30M1R5us7.cfp0SxM/O4YQzmRzy2zvQ9pgC8GG', 'vendeur', 'Hélène',    NULL, 1, 1),
    ('justine',   '$2y$10$xx4/00jinAg5ZEa30M1R5us7.cfp0SxM/O4YQzmRzy2zvQ9pgC8GG', 'vendeur', 'Justine',   NULL, 1, 1),
    ('laurence',  '$2y$10$xx4/00jinAg5ZEa30M1R5us7.cfp0SxM/O4YQzmRzy2zvQ9pgC8GG', 'vendeur', 'Laurence',  NULL, 1, 1),
    ('nina',      '$2y$10$xx4/00jinAg5ZEa30M1R5us7.cfp0SxM/O4YQzmRzy2zvQ9pgC8GG', 'vendeur', 'Nina',      NULL, 1, 1);

-- Force le changement de mot de passe a la premiere connexion.
UPDATE `users`
   SET `last_password_change` = DATE_SUB(NOW(), INTERVAL 100 DAY)
 WHERE `last_password_change` IS NULL;

-- Historique initial des mots de passe (anti-reutilisation).
INSERT IGNORE INTO `password_history` (`user_id`, `password_hash`, `changed_at`)
SELECT u.`id`, u.`password_hash`, COALESCE(u.`last_password_change`, NOW())
  FROM `users` u
 WHERE u.`password_hash` <> ''
   AND u.`id` NOT IN (SELECT `user_id` FROM (SELECT `user_id` FROM `password_history`) AS h);

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- SECTION 9 : MIGRATION (colonne manquante sur bases existantes)
-- ============================================================================
-- Idepotent : "Duplicate column name" est tolere comme succes.
ALTER TABLE `dossiers` ADD COLUMN `dl_resiliation` DATE NULL AFTER `type_resiliation`;

-- ============================================================================
-- SECTION 10 : INDEX MANQUANTS SUR BASES EXISTANTES
-- ============================================================================
-- Idepotent : "Duplicate key name" est tolere comme succes.
ALTER TABLE `dossier_historique` ADD INDEX `idx_hist_dossier_date` (`dossier_id`, `created_at`);
ALTER TABLE `dossiers` ADD INDEX `idx_dossiers_vendeur` (`vendeur_id`);
ALTER TABLE `dossiers` ADD INDEX `idx_dossiers_etat_vente` (`etat_contrat`, `date_vente`);
ALTER TABLE `dossiers` ADD INDEX `idx_dossiers_compagnie` (`compagnie`);
ALTER TABLE `users` ADD COLUMN `can_supervise` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`;
ALTER TABLE `employees` ADD COLUMN `nom` VARCHAR(150) NOT NULL DEFAULT '' AFTER `full_name`;
ALTER TABLE `employees` ADD COLUMN `prenom` VARCHAR(150) NOT NULL DEFAULT '' AFTER `nom`;
ALTER TABLE `dossier_attachments` ADD INDEX `idx_attach_dossier` (`dossier_id`);
ALTER TABLE `users` ADD INDEX `idx_users_role_nom` (`role`, `nom_complet`);
ALTER TABLE `security_events` ADD INDEX `idx_sec_events_date` (`created_at`);
ALTER TABLE `admin_notifications` ADD INDEX `idx_notif_created` (`created_at`, `id`);

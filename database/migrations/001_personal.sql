SET NAMES utf8mb4;
CREATE TABLE `auth_windows` (
  `bucket` binary(32) NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` int(10) unsigned NOT NULL,
  PRIMARY KEY (`bucket`),
  KEY `idx_auth_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE `platform_link_domains` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `hostname` varchar(253) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `challenge` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `is_available` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `hostname` (`hostname`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `platform_link_settings` (
  `id` tinyint(3) unsigned NOT NULL,
  `default_domain_id` bigint(20) unsigned DEFAULT NULL,
  `primary_state` enum('default','available','disabled') NOT NULL DEFAULT 'default',
  PRIMARY KEY (`id`),
  KEY `default_domain_id` (`default_domain_id`),
  CONSTRAINT `platform_link_settings_ibfk_1` FOREIGN KEY (`default_domain_id`) REFERENCES `platform_link_domains` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `system_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `role` enum('user','admin') NOT NULL DEFAULT 'user',
  `status` enum('pending','active','suspended') NOT NULL DEFAULT 'pending',
  `email_verified_at` datetime DEFAULT NULL,
  `terms_accepted_at` datetime DEFAULT NULL,
  `terms_version` varchar(32) DEFAULT NULL,
  `privacy_accepted_at` datetime DEFAULT NULL,
  `privacy_version` varchar(32) DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `session_version` bigint(20) unsigned NOT NULL DEFAULT 1,
  max_static_qr INT UNSIGNED DEFAULT 25,
  max_dynamic_qr INT UNSIGNED DEFAULT 5,
  max_links INT UNSIGNED DEFAULT 20,
  max_pages INT UNSIGNED DEFAULT 2,
  monthly_scans INT UNSIGNED DEFAULT 1000,
  history_days INT UNSIGNED NOT NULL DEFAULT 30,
  analytics_level ENUM('basic','advanced') NOT NULL DEFAULT 'advanced',
  can_design TINYINT NOT NULL DEFAULT 1,
  can_batches TINYINT NOT NULL DEFAULT 0,
  can_analytics TINYINT NOT NULL DEFAULT 1,
  can_export TINYINT NOT NULL DEFAULT 1,
  link_stats TINYINT NOT NULL DEFAULT 1,
  link_expiry TINYINT NOT NULL DEFAULT 1,
  qr_from_link TINYINT NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(80) DEFAULT NULL,
  `entity_id` bigint(20) unsigned DEFAULT NULL,
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details_json`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_created` (`created_at`),
  KEY `fk_audit_actor` (`actor_user_id`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`,`created_at`),
  CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `email_verification_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `idx_email_token_user` (`user_id`),
  CONSTRAINT `fk_email_token_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `link_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_link_batches_owner` (`user_id`,`id`),
  CONSTRAINT `fk_link_batch_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_reset_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `idx_reset_token_user` (`user_id`),
  CONSTRAINT `fk_reset_token_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `public_pages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `public_id` char(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `title` varchar(100) NOT NULL,
  `draft_json` mediumtext NOT NULL,
  `published_json` mediumtext DEFAULT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `published_revision` int(10) unsigned DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_public_pages_owner` (`user_id`,`deleted_at`,`id`),
  CONSTRAINT `fk_public_page_owner` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `qr_campaigns` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `status` enum('active','paused','archived') NOT NULL DEFAULT 'active',
  `starts_at` datetime DEFAULT NULL,
  `ends_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_campaign_user` (`user_id`),
  KEY `idx_campaign_user_status` (`user_id`,`status`),
  CONSTRAINT `fk_campaign_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `qr_codes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `campaign_id` bigint(20) unsigned DEFAULT NULL,
  `public_id` char(12) NOT NULL,
  `name` varchar(120) NOT NULL,
  `type` enum('url','wifi','vcard','email','phone','sms','text','whatsapp','social') NOT NULL,
  `mode` enum('static','dynamic') NOT NULL,
  `status` enum('active','paused','archived') NOT NULL DEFAULT 'active',
  `destination_url` text DEFAULT NULL,
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`payload_json`)),
  `design_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`design_json`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` bigint(20) unsigned DEFAULT NULL,
  `status_before_delete` enum('active','paused','archived') DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_qr_user_status` (`user_id`,`status`),
  KEY `idx_qr_campaign` (`campaign_id`),
  KEY `idx_qr_deleted_at` (`deleted_at`),
  KEY `fk_qr_deleted_by` (`deleted_by`),
  CONSTRAINT `fk_qr_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `qr_campaigns` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_qr_deleted_by` FOREIGN KEY (`deleted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_qr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `daily_statistics` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `qr_id` bigint(20) unsigned NOT NULL,
  `stat_date` date NOT NULL,
  `scans_total` int(10) unsigned NOT NULL DEFAULT 0,
  `visitors_approx` int(10) unsigned NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_daily_qr_date` (`qr_id`,`stat_date`),
  CONSTRAINT `fk_daily_qr` FOREIGN KEY (`qr_id`) REFERENCES `qr_codes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `qr_daily_visitors` (
  `qr_id` bigint(20) unsigned NOT NULL,
  `visit_date` date NOT NULL,
  `visitor_hash` char(64) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`qr_id`,`visit_date`,`visitor_hash`),
  KEY `idx_daily_visitors_date` (`visit_date`),
  CONSTRAINT `fk_daily_visitor_qr` FOREIGN KEY (`qr_id`) REFERENCES `qr_codes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `qr_destinations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `qr_id` bigint(20) unsigned NOT NULL,
  `destination_url` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_destination_qr` (`qr_id`,`created_at`),
  CONSTRAINT `fk_destination_qr` FOREIGN KEY (`qr_id`) REFERENCES `qr_codes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `qr_scans` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `qr_id` bigint(20) unsigned NOT NULL,
  `scanned_at` datetime NOT NULL,
  `country_code` char(2) DEFAULT NULL,
  `region` varchar(100) DEFAULT NULL,
  `device_type` enum('mobile','desktop','tablet','bot','unknown') NOT NULL DEFAULT 'unknown',
  `os_name` varchar(80) DEFAULT NULL,
  `browser_name` varchar(80) DEFAULT NULL,
  `visitor_hash` char(64) DEFAULT NULL,
  `referrer_host` varchar(190) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_scans_qr_date` (`qr_id`,`scanned_at`),
  KEY `idx_scans_date` (`scanned_at`),
  KEY `idx_scans_device_date` (`device_type`,`scanned_at`),
  KEY `idx_scans_visitor_date` (`qr_id`,`scanned_at`,`visitor_hash`),
  KEY `idx_scans_referrer_date` (`referrer_host`,`scanned_at`),
  CONSTRAINT `fk_scan_qr` FOREIGN KEY (`qr_id`) REFERENCES `qr_codes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `short_links` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `campaign_id` bigint(20) unsigned DEFAULT NULL,
  `code` char(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `title` varchar(120) NOT NULL DEFAULT '',
  `destination` varchar(3000) NOT NULL,
  `status` enum('active','paused') NOT NULL DEFAULT 'active',
  `blocked` tinyint(1) NOT NULL DEFAULT 0,
  `expires_at` datetime DEFAULT NULL,
  `clicks` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_links_owner` (`user_id`,`deleted_at`,`id`),
  KEY `idx_links_campaign` (`campaign_id`,`deleted_at`),
  CONSTRAINT `fk_link_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `qr_campaigns` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_link_owner` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `link_batch_items` (
  `batch_id` bigint(20) unsigned NOT NULL,
  `source_row` int(10) unsigned NOT NULL,
  `link_id` bigint(20) unsigned NOT NULL,
  `qr_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`batch_id`,`source_row`),
  KEY `fk_batch_items_link` (`link_id`),
  KEY `fk_batch_items_qr` (`qr_id`),
  CONSTRAINT `fk_batch_items_batch` FOREIGN KEY (`batch_id`) REFERENCES `link_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_batch_items_link` FOREIGN KEY (`link_id`) REFERENCES `short_links` (`id`),
  CONSTRAINT `fk_batch_items_qr` FOREIGN KEY (`qr_id`) REFERENCES `qr_codes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `link_daily_channels` (
  `link_id` bigint(20) unsigned NOT NULL,
  `click_date` date NOT NULL,
  `channel_type` enum('utm','referrer','direct') NOT NULL,
  `source` varchar(120) NOT NULL,
  `medium` varchar(80) NOT NULL DEFAULT '',
  `campaign` varchar(80) NOT NULL DEFAULT '',
  `clicks` bigint(20) unsigned NOT NULL DEFAULT 0,
  `automated` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`link_id`,`click_date`,`channel_type`,`source`,`medium`,`campaign`),
  CONSTRAINT `fk_link_channel_link` FOREIGN KEY (`link_id`) REFERENCES `short_links` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `link_daily_clicks` (
  `link_id` bigint(20) unsigned NOT NULL,
  `click_date` date NOT NULL,
  `clicks` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`link_id`,`click_date`),
  CONSTRAINT `fk_daily_clicks_link` FOREIGN KEY (`link_id`) REFERENCES `short_links` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `link_qr_routes` (
  `link_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`link_id`),
  CONSTRAINT `fk_link_qr_route_link` FOREIGN KEY (`link_id`) REFERENCES `short_links` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `link_daily_qr_scans` (
  `link_id` bigint(20) unsigned NOT NULL,
  `scan_date` date NOT NULL,
  `scans` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`link_id`,`scan_date`),
  CONSTRAINT `fk_link_daily_qr_scans_route` FOREIGN KEY (`link_id`) REFERENCES `link_qr_routes` (`link_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `platform_link_assignments` (
  `link_id` bigint(20) unsigned NOT NULL,
  `domain_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`link_id`),
  KEY `idx_platform_link_domain` (`domain_id`),
  CONSTRAINT `platform_link_assignments_ibfk_1` FOREIGN KEY (`link_id`) REFERENCES `short_links` (`id`) ON DELETE CASCADE,
  CONSTRAINT `platform_link_assignments_ibfk_2` FOREIGN KEY (`domain_id`) REFERENCES `platform_link_domains` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_profiles` (
  `user_id` bigint(20) unsigned NOT NULL,
  `display_name` varchar(120) DEFAULT NULL,
  `timezone` varchar(64) NOT NULL DEFAULT 'UTC',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_profile_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO platform_link_settings(id) VALUES(1);
INSERT INTO system_settings(setting_key,setting_value) VALUES('registration_open','0'),('account_defaults','{}');

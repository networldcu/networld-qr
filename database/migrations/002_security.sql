-- NETWORLD QR Personal | Account verification and activity limits
CREATE TABLE IF NOT EXISTS signup_requests (
 email varchar(190) PRIMARY KEY, full_name varchar(120) NOT NULL,
 token_hash char(64) NOT NULL UNIQUE, expires_at datetime NOT NULL, KEY(expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS email_changes (
 user_id bigint unsigned PRIMARY KEY, new_email varchar(190) NOT NULL,
 token_hash char(64) NOT NULL UNIQUE, expires_at datetime NOT NULL, KEY(expires_at),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS scan_usage (
 user_id bigint unsigned NOT NULL, month_start date NOT NULL, total bigint unsigned NOT NULL DEFAULT 0,
 PRIMARY KEY(user_id,month_start), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
INSERT IGNORE INTO scan_usage(user_id,month_start,total)
SELECT q.user_id,DATE_FORMAT(UTC_DATE(),'%Y-%m-01'),COUNT(*)
FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id
WHERE s.scanned_at>=DATE_FORMAT(UTC_DATE(),'%Y-%m-01') AND s.device_type<>'bot' AND q.deleted_at IS NULL
GROUP BY q.user_id;
CREATE TABLE IF NOT EXISTS bot_daily (
 qr_id bigint unsigned NOT NULL, day_utc date NOT NULL, hits bigint unsigned NOT NULL DEFAULT 0,
 PRIMARY KEY(qr_id,day_utc), FOREIGN KEY(qr_id) REFERENCES qr_codes(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS activity_limits (
 bucket binary(32) PRIMARY KEY, hits int unsigned NOT NULL DEFAULT 0,
 expires_at datetime NOT NULL, KEY(expires_at)
) ENGINE=InnoDB;

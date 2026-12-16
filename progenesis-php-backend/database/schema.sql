CREATE DATABASE IF NOT EXISTS progenesis_round2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE progenesis_round2;
CREATE TABLE IF NOT EXISTS admins (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(100) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS teams (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 team_name VARCHAR(120) NOT NULL UNIQUE,
 leader_name VARCHAR(120) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS competition_settings (
 id TINYINT UNSIGNED PRIMARY KEY,
 duration_minutes SMALLINT UNSIGNED NULL,
 started_at DATETIME(6) NULL,
 deadline_at DATETIME(6) NULL,
 results_published TINYINT(1) NOT NULL DEFAULT 0,
 include_previous TINYINT(1) NOT NULL DEFAULT 0,
 onsite_max DECIMAL(8,2) NOT NULL DEFAULT 30.00,
 previous_max DECIMAL(8,2) NULL DEFAULT NULL,
 CONSTRAINT pg_scoring_valid CHECK (include_previous IN (0,1) AND onsite_max > 0 AND ((include_previous=0 AND previous_max IS NULL) OR (include_previous=1 AND previous_max IS NOT NULL AND previous_max>0)))
) ENGINE=InnoDB;
INSERT IGNORE INTO competition_settings (id) VALUES (1);
CREATE TABLE IF NOT EXISTS submissions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 team_id INT UNSIGNED NOT NULL,
 drive_url VARCHAR(512) NOT NULL,
 submitted_at DATETIME(6) NOT NULL,
 declaration TINYINT(1) NULL DEFAULT NULL,
 CONSTRAINT pg_declaration_valid CHECK (declaration IS NULL OR declaration=1),
 FOREIGN KEY (team_id) REFERENCES teams(id),
 INDEX (team_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS scores (
 team_id INT UNSIGNED PRIMARY KEY,
 round1 DECIMAL(8,2) NULL,
 round2 DECIMAL(8,2) NULL,
 CONSTRAINT pg_round1_nonnegative CHECK (round1 >= 0),
 CONSTRAINT pg_round2_nonnegative CHECK (round2 >= 0),
 FOREIGN KEY (team_id) REFERENCES teams(id)
) ENGINE=InnoDB;

-- Persistent fixed-window login rate limits.
CREATE TABLE IF NOT EXISTS login_limits (
 scope VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 client_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 window_started DATETIME(6) NOT NULL,
 attempts INT UNSIGNED NOT NULL,
 PRIMARY KEY (scope,client_key),
 INDEX (window_started)
) ENGINE=InnoDB;

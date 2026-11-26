-- Certificate Generator Database Schema (MySQL 8.0+ / MariaDB 10.6+)
-- Save as: database/schema.sql

CREATE DATABASE IF NOT EXISTS cert_generator
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE cert_generator;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ---------------------------------------------------------------------------
-- 1. USERS TABLE
-- Stores accounts, email verification flags, password recovery tokens, and roles.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL,
  fullname VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL,
  sex ENUM('Male', 'Female', 'Other') NULL DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  dob DATE NULL DEFAULT NULL,
  verified_email TINYINT(1) NOT NULL DEFAULT 0,
  verification_token VARCHAR(128) NULL DEFAULT NULL,
  verification_expires DATETIME NULL DEFAULT NULL,
  user_status ENUM('Admin', 'User') NOT NULL DEFAULT 'User',
  reset_token VARCHAR(128) NULL DEFAULT NULL,
  reset_expires DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_reset_token (reset_token),
  KEY idx_users_verification_token (verification_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 2. EVENTS TABLE
-- Stores event metadata, certificate body copy, background image path,
-- LinkedIn/event caption, footer note, and drag-and-drop template_config JSON.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(200) NOT NULL,
  start_date DATE NOT NULL,
  start_time TIME NULL DEFAULT NULL,
  end_date DATE NULL DEFAULT NULL,
  end_time TIME NULL DEFAULT NULL,
  organizer VARCHAR(150) NOT NULL,
  cert_body TEXT NOT NULL,
  background_image VARCHAR(255) NOT NULL,
  event_caption VARCHAR(255) NULL DEFAULT NULL,
  footer_note VARCHAR(255) NULL DEFAULT NULL,
  template_config JSON NOT NULL,
  created_by INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_events_start_date (start_date),
  CONSTRAINT fk_events_created_by
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 3. EVENT_PROFILES TABLE
-- Links users to events with a specific role and approval status.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS event_profiles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  event_id INT UNSIGNED NOT NULL,
  role ENUM('Organiser', 'Participant', 'Fellow') NOT NULL DEFAULT 'Participant',
  status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
  reviewed_by INT UNSIGNED NULL DEFAULT NULL,
  reviewed_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_event_profiles_user_event (user_id, event_id),
  KEY idx_event_profiles_event_status (event_id, status),
  CONSTRAINT fk_ep_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ep_event
    FOREIGN KEY (event_id) REFERENCES events(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ep_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 4. ISSUED_CERTIFICATES TABLE
-- Persists unique certificate IDs, issue dates, and generated image paths
-- for public verification and LinkedIn Open Graph previews.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS issued_certificates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cert_id VARCHAR(40) NOT NULL,
  profile_id INT UNSIGNED NOT NULL,
  issue_date DATE NOT NULL,
  image_path VARCHAR(255) NOT NULL,
  download_count INT UNSIGNED NOT NULL DEFAULT 0,
  issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_issued_cert_id (cert_id),
  UNIQUE KEY uq_issued_profile_id (profile_id),
  CONSTRAINT fk_cert_profile
    FOREIGN KEY (profile_id) REFERENCES event_profiles(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 5. OPTIONAL SEED DATA FOR LOCAL TESTING
-- Default admin password below is: Admin@12345 (change immediately in production)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO users (
  username, fullname, email, sex, password_hash, dob, verified_email, user_status
) VALUES (
  'admin',
  'System Administrator',
  'admin@example.com',
  'Other',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  '1995-01-01',
  1,
  'Admin'
);

INSERT IGNORE INTO events (
  id, name, start_date, start_time, end_date, end_time,
  organizer, cert_body, background_image, event_caption, footer_note,
  template_config, created_by
) VALUES (
  1,
  'Annual Digital Builders Summit',
  '2026-11-26',
  '09:00:00',
  '2026-11-26',
  '17:00:00',
  'Digital Builders Initiative',
  'Has successfully completed the program and demonstrated active contribution throughout the event.',
  'storage/backgrounds/default-cert.png',
  'Proud to share my verified certificate from Annual Digital Builders Summit.',
  'Verify authenticity at the reference link below.',
  JSON_OBJECT(
    'canvas', JSON_OBJECT(
      'width', 1600,
      'height', 1131,
      'bg_color', '#ffffff',
      'font_file', 'assets/fonts/DejaVuSans-Bold.ttf'
    ),
    'fields', JSON_OBJECT(
      'fullname', JSON_OBJECT('x_pct', 50.0, 'y_pct', 42.0, 'size', 44, 'color', '#111827', 'align', 'center'),
      'profile_role', JSON_OBJECT('x_pct', 50.0, 'y_pct', 50.0, 'size', 22, 'color', '#2563eb', 'align', 'center'),
      'event_name', JSON_OBJECT('x_pct', 50.0, 'y_pct', 58.0, 'size', 26, 'color', '#0f172a', 'align', 'center'),
      'cert_body', JSON_OBJECT('x_pct', 50.0, 'y_pct', 66.0, 'size', 18, 'color', '#334155', 'align', 'center'),
      'organizer', JSON_OBJECT('x_pct', 28.0, 'y_pct', 82.0, 'size', 18, 'color', '#111827', 'align', 'center'),
      'issue_date', JSON_OBJECT('x_pct', 72.0, 'y_pct', 82.0, 'size', 18, 'color', '#111827', 'align', 'center'),
      'cert_id', JSON_OBJECT('x_pct', 50.0, 'y_pct', 92.0, 'size', 14, 'color', '#6b7280', 'align', 'center')
    )
  ),
  1
);
-- Upgrade an existing v1.0 database for the admin panel (v1.1).
-- Fresh installs: just import database/schema.sql instead.
USE deu_room_booking;

ALTER TABLE users
  ADD COLUMN role ENUM('student','admin') NOT NULL DEFAULT 'student' AFTER password_hash,
  ADD COLUMN noshow_reset_at DATETIME NULL COMMENT 'No-shows before this time are forgiven' AFTER role;

ALTER TABLE bookings
  ADD COLUMN cancelled_by INT UNSIGNED NULL COMMENT 'Set when staff cancelled the booking' AFTER cancelled_at;

CREATE TABLE IF NOT EXISTS admin_log (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id    INT UNSIGNED NOT NULL,
  action      VARCHAR(40)  NOT NULL,
  detail      VARCHAR(255) NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_admin_log_time (created_at),
  CONSTRAINT fk_admin_log_user FOREIGN KEY (admin_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login: admin / admin1234!
INSERT INTO users (student_id, name, email, phone, department, password_hash, role)
VALUES ('admin', 'Study Room Office', 'studyroom@deu.ac.kr', '051-890-1234', 'Information Building Office',
        '$2y$10$5BDnkjQraltgt8/LZtMg7uOFftDvPS25gOkz5uobZsdUN9Grwy.ly', 'admin');

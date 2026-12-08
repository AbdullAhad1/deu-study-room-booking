-- =====================================================================
-- DEU Study Room Booking — schema for shared hosting (InfinityFree, etc.)
--
-- Shared hosts don't allow CREATE DATABASE. Create the database in your
-- hosting control panel first, select it in phpMyAdmin, then import this
-- file. It is the same as schema.sql without the CREATE DATABASE / USE lines.
--
-- Demo logins: student 20241234 / deu1234!  ·  staff admin / admin1234!
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS admin_log;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS notices;
DROP TABLE IF EXISTS rooms;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Students
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id             INT UNSIGNED      NOT NULL AUTO_INCREMENT,
  student_id     VARCHAR(10)       NOT NULL,
  name           VARCHAR(60)       NOT NULL,
  email          VARCHAR(120)      NOT NULL,
  phone          VARCHAR(20)       NULL,
  department     VARCHAR(80)       NOT NULL,
  year_level     TINYINT UNSIGNED  NULL,
  password_hash  VARCHAR(255)      NOT NULL,
  role           ENUM('student','admin') NOT NULL DEFAULT 'student',
  noshow_reset_at DATETIME         NULL COMMENT 'No-shows before this time are forgiven',
  notify_email   TINYINT(1)        NOT NULL DEFAULT 1,
  notify_push    TINYINT(1)        NOT NULL DEFAULT 1,
  notify_sms     TINYINT(1)        NOT NULL DEFAULT 0,
  dark_mode      TINYINT(1)        NOT NULL DEFAULT 0,
  default_floor  TINYINT UNSIGNED  NOT NULL DEFAULT 3,
  last_login_at  DATETIME          NULL,
  created_at     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_student_id (student_id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Study rooms. map_slot is the room's fixed position on the floor plan:
--   top row 1-3, bottom row 4-7 (1F uses 4-7; the top is the lobby).
-- ---------------------------------------------------------------------
CREATE TABLE rooms (
  id              SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code            VARCHAR(10)       NOT NULL,
  floor           TINYINT UNSIGNED  NOT NULL,
  wing            VARCHAR(20)       NOT NULL,
  capacity        TINYINT UNSIGNED  NOT NULL,
  map_slot        TINYINT UNSIGNED  NOT NULL,
  has_projector   TINYINT(1)        NOT NULL DEFAULT 0,
  has_monitor     TINYINT(1)        NOT NULL DEFAULT 0,
  has_whiteboard  TINYINT(1)        NOT NULL DEFAULT 1,
  is_active       TINYINT(1)        NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rooms_code (code),
  UNIQUE KEY uq_rooms_slot (floor, map_slot),
  CONSTRAINT ck_rooms_capacity CHECK (capacity BETWEEN 1 AND 30),
  CONSTRAINT ck_rooms_slot CHECK (map_slot BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Reservations
--   reserved -> checked_in -> completed
--   reserved -> cancelled | no_show
-- ---------------------------------------------------------------------
CREATE TABLE bookings (
  id              INT UNSIGNED      NOT NULL AUTO_INCREMENT,
  room_id         SMALLINT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED      NOT NULL,
  booking_date    DATE              NOT NULL,
  start_time      TIME              NOT NULL,
  end_time        TIME              NOT NULL,
  purpose         VARCHAR(100)      NOT NULL,
  participants    VARCHAR(255)      NULL COMMENT 'Comma-separated student IDs (excluding the booker)',
  headcount       TINYINT UNSIGNED  NOT NULL DEFAULT 1,
  status          ENUM('reserved','checked_in','completed','cancelled','no_show') NOT NULL DEFAULT 'reserved',
  checked_in_at   DATETIME          NULL,
  checked_out_at  DATETIME          NULL,
  cancelled_at    DATETIME          NULL,
  cancelled_by    INT UNSIGNED      NULL COMMENT 'Set when staff cancelled the booking',
  created_at      DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bookings_room_day (room_id, booking_date, status),
  KEY idx_bookings_user_day (user_id, booking_date, status),
  KEY idx_bookings_status (status, booking_date),
  CONSTRAINT fk_bookings_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE RESTRICT,
  CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT ck_bookings_time CHECK (end_time > start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Audit trail of admin actions
-- ---------------------------------------------------------------------
CREATE TABLE admin_log (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id    INT UNSIGNED NOT NULL,
  action      VARCHAR(40)  NOT NULL,
  detail      VARCHAR(255) NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_admin_log_time (created_at),
  CONSTRAINT fk_admin_log_user FOREIGN KEY (admin_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Notices
-- ---------------------------------------------------------------------
CREATE TABLE notices (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category      ENUM('announcement','guideline','maintenance') NOT NULL,
  title         VARCHAR(160) NOT NULL,
  summary       VARCHAR(255) NOT NULL,
  body          TEXT         NOT NULL,
  is_pinned     TINYINT(1)   NOT NULL DEFAULT 0,
  published_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_notices_list (is_pinned, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- Reference data
-- =====================================================================

-- Password for all accounts: deu1234!
INSERT INTO users (student_id, name, email, phone, department, year_level, password_hash, default_floor) VALUES
('20241234', 'Ahad',            'ahad@deu.ac.kr',      '010-2481-7730', 'Computer Software Engineering', 3, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20231001', 'Kim Minji',       'minji.kim@deu.ac.kr', '010-5512-0911', 'Computer Software Engineering', 4, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20221456', 'Lee Junho',       'junho.lee@deu.ac.kr', '010-7720-4418', 'Information Security',          4, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 2),
('20240877', 'Park Seoyeon',    'seoyeon.park@deu.ac.kr', NULL,          'Artificial Intelligence',       1, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 4),
('20211320', 'Choi Hyunwoo',    'hyunwoo.choi@deu.ac.kr', '010-3307-2265', 'Game Engineering',           4, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 5),
('20230542', 'Jung Yuna',       'yuna.jung@deu.ac.kr', '010-9184-6602', 'Computer Software Engineering', 2, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3);

INSERT INTO users (student_id, name, email, phone, department, year_level, password_hash, default_floor) VALUES
('20220318', 'Han Jisoo', 'jisoo.han@deu.ac.kr', NULL, 'Computer Software Engineering', 4, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20230777', 'Yoon Seojun', 'seojun.yoon@deu.ac.kr', NULL, 'Information Security', 3, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20240115', 'Kang Hayoon', 'hayoon.kang@deu.ac.kr', NULL, 'Artificial Intelligence', 1, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20210904', 'Lim Dohyun', 'dohyun.lim@deu.ac.kr', NULL, 'Game Engineering', 4, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20230211', 'Song Eunji', 'eunji.song@deu.ac.kr', NULL, 'Computer Software Engineering', 2, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20220630', 'Oh Taeyang', 'taeyang.oh@deu.ac.kr', NULL, 'Computer Engineering', 3, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20240352', 'Shin Yerin', 'yerin.shin@deu.ac.kr', NULL, 'Computer Engineering', 1, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20211187', 'Kwon Minseok', 'minseok.kwon@deu.ac.kr', NULL, 'Information Security', 4, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20230468', 'Baek Sora', 'sora.baek@deu.ac.kr', NULL, 'Artificial Intelligence', 2, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3),
('20220895', 'Seo Jihun', 'jihun.seo@deu.ac.kr', NULL, 'Computer Software Engineering', 3, '$2y$10$jUzulDzuWv0SkSW0CKb61.UEpKEgAMiIJ6LCwzaqxVhUxOJ18N4c6', 3);

-- Study room office staff account. Login: admin / admin1234!
INSERT INTO users (student_id, name, email, phone, department, year_level, password_hash, role, default_floor) VALUES
('admin', 'Study Room Office', 'studyroom@deu.ac.kr', '051-890-1234', 'Information Building Office', NULL, '$2y$10$5BDnkjQraltgt8/LZtMg7uOFftDvPS25gOkz5uobZsdUN9Grwy.ly', 'admin', 3);

INSERT INTO rooms (code, floor, wing, capacity, map_slot, has_projector, has_monitor) VALUES
('101', 1, 'West Wing', 4, 4, 0, 1),
('102', 1, 'West Wing', 4, 5, 0, 1),
('103', 1, 'East Wing', 6, 6, 1, 0),
('104', 1, 'East Wing', 10, 7, 1, 0),
('201', 2, 'West Wing', 6, 1, 1, 0),
('202', 2, 'Central', 8, 2, 1, 0),
('203', 2, 'East Wing', 6, 3, 1, 0),
('204', 2, 'West Wing', 4, 4, 0, 1),
('205', 2, 'West Wing', 4, 5, 0, 1),
('206', 2, 'East Wing', 4, 6, 0, 1),
('207', 2, 'East Wing', 10, 7, 1, 0),
('301', 3, 'West Wing', 6, 1, 1, 0),
('302', 3, 'Central', 8, 2, 1, 0),
('303', 3, 'East Wing', 6, 3, 1, 0),
('304', 3, 'West Wing', 4, 4, 0, 1),
('305', 3, 'West Wing', 4, 5, 0, 1),
('306', 3, 'East Wing', 4, 6, 0, 1),
('307', 3, 'East Wing', 10, 7, 1, 0),
('401', 4, 'West Wing', 6, 1, 1, 0),
('402', 4, 'Central', 6, 2, 1, 0),
('403', 4, 'East Wing', 6, 3, 1, 0),
('404', 4, 'West Wing', 4, 4, 0, 1),
('405', 4, 'West Wing', 4, 5, 0, 1),
('406', 4, 'East Wing', 4, 6, 0, 1),
('407', 4, 'East Wing', 10, 7, 1, 0),
('501', 5, 'West Wing', 6, 1, 1, 0),
('502', 5, 'Central', 8, 2, 1, 0),
('503', 5, 'East Wing', 6, 3, 1, 0),
('504', 5, 'West Wing', 4, 4, 0, 1),
('505', 5, 'West Wing', 4, 5, 0, 1),
('506', 5, 'East Wing', 4, 6, 0, 1),
('507', 5, 'East Wing', 12, 7, 1, 0);

INSERT INTO notices (category, title, summary, body, is_pinned, published_at) VALUES
('announcement',
 'Final exam period: weekend access and high demand',
 'Rooms are open every day from Dec 8 to Dec 19. Please release bookings you no longer need.',
 'During the final exam period (Dec 8 – Dec 19) all study rooms in the Information Building are open on weekends with the usual hours, 08:00–22:00.

Demand is very high during this period. If your plans change, cancel your booking from My Bookings so another group can use the room. Unused bookings are released automatically 15 minutes after the start time and recorded as a no-show.

Good luck with your exams.',
 1, '2026-12-05 09:00:00'),

('guideline',
 'Study room booking guidelines',
 'Opening hours, booking limits and how check-in works.',
 'Study rooms are reserved for currently enrolled Dong-eui University students.

- Hours: 08:00–22:00, bookable in 30-minute steps.
- A single booking can last up to 3 hours.
- Each student can book up to 5 hours per day in total.
- Rooms can be booked up to 14 days in advance.
- Check in from 10 minutes before your start time until 15 minutes after it.
- The number of people in the room must not exceed the posted seat count.

If you finish early, check out from My Bookings so the room is released for others.',
 1, '2026-09-01 09:00:00'),

('guideline',
 'No-show and penalty policy update',
 '3 no-shows within 30 days suspends booking for 14 days.',
 'A booking that is not checked in within 15 minutes of its start time is released and counted as a no-show.

- 3 no-shows within 30 days: booking privileges are suspended for 14 days from the most recent no-show.
- Cancelling before the start time never counts as a no-show.
- Bookings you are already checked in to are not affected by a suspension.

If you believe a no-show was recorded in error, contact the help desk with your booking details.',
 0, '2026-12-02 10:30:00'),

('maintenance',
 '3F Wi-Fi maintenance — Sat, Dec 12, 06:00–09:00',
 'Wireless access on the 3rd floor will be unavailable during the maintenance window.',
 'The campus network team will replace the wireless access points on the 3rd floor of the Information Building on Saturday, December 12, from 06:00 to 09:00.

Rooms 301–307 remain bookable, but Wi-Fi will be unavailable until 09:00. The wired ports at each table are not affected.',
 0, '2026-11-26 14:00:00'),

('maintenance',
 'Projector replacement in Rooms 401 and 407',
 'Both rooms remain bookable; the projectors will be swapped during the week of Dec 14.',
 'New laser projectors will be installed in Rooms 401 and 407 between December 14 and December 16. Installation happens before 08:00, so bookings are not affected.

HDMI and USB-C cables are provided at the table. Please do not unplug or move the projector cables.',
 0, '2026-11-20 11:00:00'),

('guideline',
 'Food, noise and cleanup',
 'Leave the room the way you would like to find it.',
 'Covered drinks are allowed. Please eat in the 1F lounge instead of the study rooms.

- Keep your voice down in the hallways; the rooms are not soundproof.
- Wipe the whiteboard and take your rubbish with you when you leave.
- Report broken equipment to the help desk so it can be fixed quickly.',
 0, '2026-10-14 09:00:00'),

('announcement',
 'Lost and found items from study rooms',
 'Items left behind are kept at the 1F information desk for 30 days.',
 'Items found in the study rooms are taken to the information desk in the 1F lobby. They are kept for 30 days, after which they are handed to the university lost and found office.

Bring your student ID when you collect an item.',
 0, '2026-10-02 16:00:00');

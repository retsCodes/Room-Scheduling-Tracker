-- Migration 009: notifications table (round 39).
-- One row per in-app notification: instructors learn the status of the
-- rooms they scheduled (confirmed, cancelled, moved, edited...), admins
-- learn about new schedules waiting for confirmation and about schedules
-- other people changed. Run once on an existing database; a fresh import
-- of database/rst_db.sql already includes this table.
CREATE TABLE IF NOT EXISTS tblNotifications (
  notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  type            VARCHAR(50) NOT NULL,
  title           VARCHAR(255) NOT NULL,
  body            TEXT NULL,
  link            VARCHAR(255) NULL,
  schedule_id     INT UNSIGNED NULL,
  is_read         TINYINT(1) NOT NULL DEFAULT 0,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (notification_id),
  KEY idx_notifications_user (user_id, is_read, created_at),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id)
    REFERENCES tblUsers (user_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_notifications_schedule FOREIGN KEY (schedule_id)
    REFERENCES tblSchedules (schedule_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

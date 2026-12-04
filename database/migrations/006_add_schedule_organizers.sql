-- Schedule organizers (round 25): an optional display name for the organizer
-- plus zero or more existing accounts that count as organizers of the
-- schedule (they can edit it, like its creator). Run once on an existing
-- database; fresh installs already have it in database/rst_db.sql.
ALTER TABLE tblSchedules ADD COLUMN organizer_text VARCHAR(255) NULL AFTER organizer_id;
CREATE TABLE IF NOT EXISTS tblScheduleOrganizers (
  schedule_organizer_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  schedule_id           INT UNSIGNED NOT NULL,
  user_id               INT UNSIGNED NOT NULL,
  PRIMARY KEY (schedule_organizer_id),
  UNIQUE KEY uq_schedule_organizer (schedule_id, user_id),
  CONSTRAINT fk_so_schedule FOREIGN KEY (schedule_id)
    REFERENCES tblSchedules (schedule_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_so_user FOREIGN KEY (user_id)
    REFERENCES tblUsers (user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

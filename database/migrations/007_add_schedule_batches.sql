-- Migration 007 — bulk schedule uploads (round 26).
-- tblScheduleBatches groups the schedules created from one uploaded Excel
-- file; tblSchedules.batch_id links each schedule to its batch. Deleting a
-- batch deletes its schedules (and their occurrences/days/exceptions, which
-- already cascade from tblSchedules).
--
-- Run once on an existing database. On Bot-Hosting's query editor, run the
-- statements one at a time, in order. Fresh installs already have these in
-- rst_db.sql.

CREATE TABLE IF NOT EXISTS tblScheduleBatches (
  batch_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uploaded_by     INT UNSIGNED NOT NULL,
  source_filename VARCHAR(255) NOT NULL,
  instructor_name VARCHAR(255) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (batch_id),
  CONSTRAINT fk_batches_uploader FOREIGN KEY (uploaded_by)
    REFERENCES tblUsers (user_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tblSchedules ADD COLUMN batch_id INT UNSIGNED NULL AFTER organizer_text;

ALTER TABLE tblSchedules ADD CONSTRAINT fk_schedules_batch FOREIGN KEY (batch_id)
  REFERENCES tblScheduleBatches (batch_id) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE tblSchedules ADD KEY idx_schedules_batch (batch_id);

-- 004 — add an optional section (e.g. BSIT-1A) to each schedule.
-- Run once on an existing database (XAMPP or the live Bot-Hosting DB).
-- The app works without this column (it detects it and hides the
-- section badge/filter until the column exists), but sections only
-- show and filter once it is added.
ALTER TABLE tblSchedules ADD COLUMN section VARCHAR(100) NULL AFTER schedule_description;

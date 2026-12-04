-- Migration 008: keep the rows a bulk upload skipped on the batch, so they
-- can be retried once their rooms exist (round 31). Works on MySQL and
-- SQLite. Until it is run, skipped rows are simply not stored (the upload
-- itself still works).
ALTER TABLE tblScheduleBatches ADD COLUMN skipped_json TEXT NULL;

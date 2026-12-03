-- 005 — rename the student leadership roles and drop the unused ones.
-- Run once on an existing database (XAMPP or the live Bot-Hosting DB).
-- The app's role list is now: admin, teacher, student, student_officer,
-- student_mayor. Anyone still on an old role is moved to student below,
-- an admin can re-assign them afterwards.
UPDATE tblUsers SET role = 'student_officer' WHERE role = 'officer';
UPDATE tblUsers SET role = 'student_mayor' WHERE role = 'mayor';
UPDATE tblUsers SET role = 'student' WHERE role IN ('scheduler', 'viewer');

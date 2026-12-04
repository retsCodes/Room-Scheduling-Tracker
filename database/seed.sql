-- ============================================================================
-- Room Scheduling Tracker — demo seed data
-- Run AFTER database/rst_db.sql:
--   mysql -u root -p rst_db < database/seed.sql
--
-- Demo logins (password for all three is: password123)
--   admin   / admin@example.com    — role: admin
--   jdoe    / jdoe@example.com     — role: teacher
--   ana     / ana@example.com      — role: student, BSIT-1A
-- Change these passwords (or delete the demo users) before going live.
-- The hashes below are password_hash('password123', PASSWORD_DEFAULT).
-- ============================================================================
USE rst_db;

INSERT INTO tblUsers (user_id, username, email, password_hash, role, section, org_name, phone_number) VALUES
(1, 'admin', 'admin@example.com', '$2y$10$lVgcRx0KA..y2Hy4mPUlvupUGYu9Ptx5pHSW85DmBq7WGeCUDeVzq', 'admin', NULL, NULL, '+63917-123-4567'),
(2, 'jdoe',  'jdoe@example.com',  '$2y$10$lVgcRx0KA..y2Hy4mPUlvupUGYu9Ptx5pHSW85DmBq7WGeCUDeVzq', 'teacher', NULL, NULL, '+63917-123-4568'),
(3, 'ana',   'ana@example.com',   '$2y$10$lVgcRx0KA..y2Hy4mPUlvupUGYu9Ptx5pHSW85DmBq7WGeCUDeVzq', 'student', 'BSIT-1A', 'Computer Science Society', '+63917-123-4569'),
(4, 'officer', 'officer@example.com', '$2y$10$lVgcRx0KA..y2Hy4mPUlvupUGYu9Ptx5pHSW85DmBq7WGeCUDeVzq', 'student_officer', 'BSIT-2A', 'Computer Science Society', '+63917-123-4570'),
(5, 'mayor',   'mayor@example.com',   '$2y$10$lVgcRx0KA..y2Hy4mPUlvupUGYu9Ptx5pHSW85DmBq7WGeCUDeVzq', 'student_mayor', 'BSIT-1A', NULL, '+63917-123-4571')
ON DUPLICATE KEY UPDATE username = VALUES(username);

INSERT INTO tblMaps (map_id, map_name, floor_number, map_width, map_height, background_image, map_status, decorations) VALUES
(1, 'Main Building - Floor 1', 1, 1200.00, 800.00, NULL, 'active', NULL),
(2, 'Main Building - Floor 2', 2, 1200.00, 800.00, NULL, 'active', '[{"type":"box","x":20,"y":50,"width":110,"height":40,"fill":"#94a3b8","label":"CR 1"},{"type":"box","x":20,"y":124,"width":110,"height":40,"fill":"#94a3b8","label":"CR 2"},{"type":"box","x":20,"y":168,"width":110,"height":40,"fill":"#94a3b8","label":"CR 3"},{"type":"box","x":20,"y":272,"width":110,"height":40,"fill":"#94a3b8","label":"HR CR"},{"type":"box","x":20,"y":316,"width":110,"height":40,"fill":"#94a3b8","label":"Tech CR"},{"type":"box","x":20,"y":450,"width":110,"height":40,"fill":"#94a3b8","label":"CR 4"},{"type":"box","x":20,"y":524,"width":110,"height":40,"fill":"#94a3b8","label":"CR 5"},{"type":"box","x":20,"y":598,"width":110,"height":40,"fill":"#94a3b8","label":"CR 6"},{"type":"box","x":20,"y":642,"width":110,"height":40,"fill":"#94a3b8","label":"CR 7"}]'),
(3, 'Main Building - Floor 3', 3, 1200.00, 800.00, NULL, 'active', NULL)
ON DUPLICATE KEY UPDATE map_name = VALUES(map_name);

-- Rooms use map-relative coordinates (map is 1200 x 800).
-- rectangle: {"type":"rectangle","x":..,"y":..,"width":..,"height":..}
-- polygon:   {"type":"polygon","points":[{"x":..,"y":..}, ...]}
INSERT INTO tblRooms (room_id, map_id, room_name, shape_type, shape_data, room_description, room_status) VALUES
(212, 1, 'GROUND', 'rectangle', '{"height":280,"type":"rectangle","width":630,"x":450,"y":470}', 'Common area', 'unavailable'),
(101, 1, 'ROOM 101', 'rectangle', '{"height":65,"type":"rectangle","width":270,"x":30,"y":25}', 'Lecture room', 'active'),
(102, 1, 'ROOM 102', 'rectangle', '{"height":65,"type":"rectangle","width":270,"x":30,"y":90}', 'Lecture room', 'active'),
(103, 1, 'ROOM 103', 'rectangle', '{"height":65,"type":"rectangle","width":270,"x":30,"y":155}', 'Lecture room', 'active'),
(205, 1, 'ROOM 105', 'rectangle', '{"height":65,"type":"rectangle","width":270,"x":30,"y":660}', 'Lecture room', 'active'),
(208, 1, 'ROOM 106', 'rectangle', '{"height":65,"type":"rectangle","width":270,"x":450,"y":350}', 'Lecture room', 'active'),
(207, 1, 'ROOM 107', 'rectangle', '{"height":65,"type":"rectangle","width":270,"x":450,"y":285}', 'Lecture room', 'active'),
(211, 1, 'ROOM 110', 'rectangle', '{"height":65,"type":"rectangle","width":270,"x":810,"y":350}', 'Lecture room', 'active'),
(210, 1, 'ROOM 111', 'rectangle', '{"height":65,"type":"rectangle","width":270,"x":810,"y":285}', 'Lecture room', 'active'),
(206, 1, 'SLAB 1', 'rectangle', '{"height":65,"type":"rectangle","width":270,"x":450,"y":220}', 'Laboratory', 'active'),
(209, 1, 'SLAB 3', 'rectangle', '{"height":65,"type":"rectangle","width":270,"x":810,"y":220}', 'Laboratory', 'active'),
(222, 2, 'Library', 'rectangle', '{"height":110,"type":"rectangle","width":540,"x":640,"y":20}', 'Library', 'active'),
(201, 2, 'Room 201', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":20}', 'Lecture room', 'active'),
(202, 2, 'Room 202', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":82}', 'Lecture room', 'active'),
(213, 2, 'Room 203', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":144}', 'Lecture room', 'active'),
(214, 2, 'Room 204', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":206}', 'Lecture room', 'active'),
(215, 2, 'Room 205', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":268}', 'Lecture room', 'active'),
(216, 2, 'Room 206', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":330}', 'Lecture room', 'active'),
(218, 2, 'Room 207', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":454}', 'Lecture room', 'active'),
(219, 2, 'Room 208', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":516}', 'Lecture room', 'active'),
(220, 2, 'Room 209', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":578}', 'Lecture room', 'active'),
(221, 2, 'Room 210', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":640}', 'Lecture room', 'active'),
(224, 2, 'Room 214', 'rectangle', '{"height":90,"type":"rectangle","width":170,"x":1000,"y":140}', 'Lecture room', 'active'),
(223, 2, 'Room 215', 'rectangle', '{"height":90,"type":"rectangle","width":170,"x":640,"y":140}', 'Lecture room', 'active'),
(225, 2, 'Science Lab', 'rectangle', '{"height":76,"type":"rectangle","width":420,"x":250,"y":714}', 'Laboratory', 'active'),
(217, 2, 'Technical', 'rectangle', '{"height":56,"type":"rectangle","width":250,"x":330,"y":392}', 'Technical room', 'active'),
(243, 3, 'Auditorium', 'rectangle', '{"height":210,"type":"rectangle","width":690,"x":480,"y":20}', 'Auditorium', 'active'),
(236, 3, 'HM Room', 'rectangle', '{"height":95,"type":"rectangle","width":270,"x":30,"y":120}', 'HM Room', 'active'),
(241, 3, 'Linux', 'rectangle', '{"height":85,"type":"rectangle","width":270,"x":30,"y":580}', 'Computer laboratory', 'active'),
(242, 3, 'NLAB', 'rectangle', '{"height":110,"type":"rectangle","width":380,"x":30,"y":670}', 'Laboratory', 'active'),
(240, 3, 'Room 301', 'rectangle', '{"height":60,"type":"rectangle","width":270,"x":30,"y":515}', 'Lecture room', 'active'),
(235, 3, 'Room 302', 'rectangle', '{"height":95,"type":"rectangle","width":270,"x":30,"y":20}', 'Lecture room', 'active'),
(239, 3, 'SLAB 2', 'rectangle', '{"height":70,"type":"rectangle","width":270,"x":30,"y":440}', 'Laboratory', 'active'),
(238, 3, 'SLAB 4', 'rectangle', '{"height":70,"type":"rectangle","width":270,"x":30,"y":365}', 'Laboratory', 'active'),
(237, 3, 'SLAB 5', 'rectangle', '{"height":95,"type":"rectangle","width":270,"x":30,"y":220}', 'Laboratory', 'active')
ON DUPLICATE KEY UPDATE room_name = VALUES(room_name);

INSERT INTO tblSchedules (schedule_id, organizer_id, room_id, schedule_title, schedule_description, section, recurrence_type, start_date, end_date, start_time, end_time, schedule_status) VALUES
(25, 2, 101, 'IT Department Meeting', 'Weekly department coordination meeting', NULL, 'weekly', '2026-11-02', '2026-12-31', '09:00:00', '10:30:00', 'active'),
(26, 2, 102, 'BSIT-1A Lecture', 'Intro to Programming', 'BSIT-1A', 'weekly', '2026-11-02', '2026-12-31', '13:00:00', '14:30:00', 'active'),
(27, 3, 201, 'CSS Org Meeting', 'Computer Science Society planning', 'BSIT-1A', 'one_time', '2026-11-09', NULL, '15:00:00', '16:00:00', 'active')
ON DUPLICATE KEY UPDATE schedule_title = VALUES(schedule_title);

-- Weekly schedules repeat on these weekdays (1 = Monday .. 7 = Sunday).
INSERT INTO tblScheduleDays (schedule_id, day_of_week) VALUES
(25, 1),
(26, 1), (26, 3), (26, 5)
ON DUPLICATE KEY UPDATE day_of_week = VALUES(day_of_week);

-- One skipped occurrence, as in the spreadsheet example.
INSERT INTO tblScheduleExceptions (schedule_id, original_date, exception_type, exception_reason, created_by) VALUES
(25, '2026-11-09', 'skipped', 'Room unavailable for maintenance', 2)
ON DUPLICATE KEY UPDATE exception_reason = VALUES(exception_reason);

-- Occurrences are normally generated by the app when a schedule is saved.
-- These rows let the demo work immediately after importing seed.sql alone.
INSERT INTO tblScheduleOccurrences (schedule_id, occurrence_date, room_id, start_time, end_time, occurrence_status) VALUES
(25, '2026-11-02', 101, '09:00:00', '10:30:00', 'scheduled'),
(25, '2026-11-16', 101, '09:00:00', '10:30:00', 'scheduled'),
(26, '2026-11-02', 102, '13:00:00', '14:30:00', 'scheduled'),
(26, '2026-11-04', 102, '13:00:00', '14:30:00', 'scheduled'),
(27, '2026-11-09', 201, '15:00:00', '16:00:00', 'scheduled')
ON DUPLICATE KEY UPDATE occurrence_status = VALUES(occurrence_status);

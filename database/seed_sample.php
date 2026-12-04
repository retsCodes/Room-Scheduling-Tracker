<?php
declare(strict_types=1);

// Ultimate sample data (rounds 40 + 43): real people, schedules from December
// 2026 to January 2027, bulk upload groups, moved / skipped / cancelled
// bookings, and notifications — the system at its fullest. Round 43 added
// two more bulk groups (GARCIA, SANTOS), seven more notifications (13 in
// total), and made the script safe to re-run: every section checks what is
// already there and only adds the missing pieces.
//
// Run once from the project root:
//     php database/seed_sample.php
//
// It uses the project's own .env database (MySQL on XAMPP, or SQLite),
// so it works wherever the app runs. It only adds data: the maps and
// rooms are left exactly as they are — every sample schedule uses the
// rooms that already exist (101-103, 201-202). It also writes
// database/sample_data.sql (the same rows as MySQL INSERTs) for importing
// on a database the script cannot reach, e.g. the live Bot-Hosting DB.
//
// Safe to re-run: every section below checks for its own marker and only
// adds the missing pieces, so running it again after an earlier version
// adds just the new groups and notifications instead of duplicating
// anything. The SQL dump is regenerated from everything present, so it
// always holds the full sample set.
// Needs migrations 004 (sections), 006 (organizers), 007 (batches),
// 008 (skipped rows) and 009 (notifications) for the full showcase;
// anything whose migration is missing is skipped with a warning.

$root = dirname(__DIR__);
chdir($root);
require $root . '/core/helpers.php';
spl_autoload_register(function (string $class) use ($root): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $map = [
        'Core\\' => 'core/',
        'Models\\' => 'models/',
        'Services\\' => 'services/',
        'Controllers\\' => 'controllers/',
    ];
    foreach ($map as $ns => $dir) {
        if (str_starts_with($relative, $ns)) {
            $file = $root . '/' . $dir . str_replace('\\', '/', substr($relative, strlen($ns))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

use App\Core\Database;
use App\Models\Schedule;
use App\Models\ScheduleBatch;
use App\Models\ScheduleException;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\RecurrenceService;

$config = require $root . '/config/config.php';
$db = Database::getInstance($config);
$users = new User($db);
$schedules = new Schedule($db);
$occurrences = new ScheduleOccurrence($db);
$exceptions = new ScheduleException($db);
$batches = new ScheduleBatch($db);
$recurrence = new RecurrenceService($occurrences, $exceptions);
$notif = new NotificationService($db);

$created = [
    'users' => [], 'schedules' => [], 'days' => [], 'organizers' => [],
    'batches' => [], 'exceptions' => [], 'occurrences' => [], 'notifications' => [],
];
$warnings = [];

// Already seeded? Each section below checks for its own marker and skips
// what is already there, so a second run only adds the missing pieces.
$seededUsers = $users->findByUsername('maria.santos') !== null;

// What the database supports (graceful degradation, same as the app).
$hasSection = $schedules->hasSectionColumn();
$hasOrganizers = $schedules->hasOrganizersTable() && $schedules->hasOrganizerTextColumn();
$hasBatches = $schedules->hasBatchColumn();
$hasSkipped = $hasBatches && $batches->hasSkippedColumn();
$hasNotif = $notif->hasTable();
if (!$hasSection) $warnings[] = 'migration 004 (section column) is missing — sections will be skipped';
if (!$hasOrganizers) $warnings[] = 'migration 006 (organizers) is missing — organizer text and accounts will be skipped';
if (!$hasBatches) $warnings[] = 'migration 007 (batches) is missing — bulk upload groups will be skipped';
if ($hasBatches && !$hasSkipped) $warnings[] = 'migration 008 (skipped_json) is missing — the skipped row on the LIM group will be skipped';
if (!$hasNotif) $warnings[] = 'migration 009 (notifications) is missing — sample notifications will be skipped';

// --- People (all log in with password123) ---------------------------------
$people = [
    ['username' => 'maria.santos', 'email' => 'maria.santos@aclc.edu.ph', 'role' => 'teacher', 'phone_number' => '09171234501'],
    ['username' => 'jose.reyes', 'email' => 'jose.reyes@aclc.edu.ph', 'role' => 'teacher', 'phone_number' => '09171234502'],
    ['username' => 'katrina.lim', 'email' => 'katrina.lim@aclc.edu.ph', 'role' => 'teacher', 'phone_number' => '09171234503'],
    ['username' => 'paolo.garcia', 'email' => 'paolo.garcia@aclc.edu.ph', 'role' => 'teacher', 'phone_number' => '09171234504'],
    ['username' => 'miguel.torres', 'email' => 'miguel.torres@aclc.edu.ph', 'role' => 'student', 'section' => 'BSIT-2A', 'phone_number' => '09171234505'],
    ['username' => 'sofia.mendoza', 'email' => 'sofia.mendoza@aclc.edu.ph', 'role' => 'student', 'section' => 'BSIT-1A', 'phone_number' => '09171234506'],
    ['username' => 'carlo.aquino', 'email' => 'carlo.aquino@aclc.edu.ph', 'role' => 'student_officer', 'section' => 'BSIT-2A', 'org_name' => 'Computer Science Society', 'phone_number' => '09171234507'],
    ['username' => 'angela.cruz', 'email' => 'angela.cruz@aclc.edu.ph', 'role' => 'student_mayor', 'section' => 'BSIT-3A', 'phone_number' => '09171234508'],
    ['username' => 'ramon.villanueva', 'email' => 'ramon.villanueva@aclc.edu.ph', 'role' => 'admin', 'phone_number' => '09171234509'],
];
$uid = [];
if (!$seededUsers) {
    foreach ($people as $p) {
        $id = $users->create(array_merge($p, ['password' => 'password123']));
        $uid[$p['username']] = $id;
        $created['users'][] = $id;
    }
} else {
    // Already there: look the ids up so the sections below can use them.
    foreach ($people as $p) {
        $row = $users->findByUsername($p['username']);
        if ($row) {
            $uid[$p['username']] = (int) $row['user_id'];
            $created['users'][] = (int) $row['user_id'];
        }
    }
}
$adminId = 1; // the seed admin

// --- Schedules --------------------------------------------------------------
// $rooms are the existing ones only: 101, 102, 103, 201, 202.
$mk = function (array $s, string $createdAt) use ($schedules, $recurrence, $db, &$created): int {
    // Idempotent: a re-run finds the schedule by title and reuses it.
    $existing = $db->one('SELECT schedule_id FROM tblSchedules WHERE schedule_title = ?', [$s['schedule_title']]);
    if ($existing) {
        $id = (int) $existing['schedule_id'];
    } else {
        $id = $schedules->create($s);
        $recurrence->generate($schedules->find($id));
        $db->run('UPDATE tblSchedules SET created_at = ? WHERE schedule_id = ?', [$createdAt, $id]);
    }
    $created['schedules'][] = $id;
    $created['occurrences'] = array_merge(
        $created['occurrences'],
        array_map(fn ($r) => (int) $r['occurrence_id'], $db->all(
            'SELECT occurrence_id FROM tblScheduleOccurrences WHERE schedule_id = ? ORDER BY occurrence_date', [$id]
        ))
    );
    return $id;
};
$dec = '2026-12-07'; // first Monday of the sample term
$end = '2027-01-29';

// Today (Dec 4, 2026) — so the admin dashboard's "Today's schedule" is
// populated the moment the data lands.
$s1 = $mk(['organizer_id' => $uid['maria.santos'], 'room_id' => 101, 'schedule_title' => 'Faculty Orientation', 'schedule_description' => 'Orientation for new IT faculty.', 'recurrence_type' => 'one_time', 'start_date' => '2026-12-04', 'end_date' => null, 'start_time' => '10:00', 'end_time' => '11:30', 'admin_confirmed' => 1], '2026-12-01 09:00:00');
$s2 = $mk(['organizer_id' => $uid['carlo.aquino'], 'room_id' => 202, 'schedule_title' => 'CSS Planning Session', 'schedule_description' => 'Computer Science Society plans the Christmas outreach.', 'recurrence_type' => 'one_time', 'start_date' => '2026-12-04', 'end_date' => null, 'start_time' => '14:00', 'end_time' => '15:30', 'admin_confirmed' => 1], '2026-12-01 10:00:00');

// Weekly lectures, Dec 7 - Jan 29.
$s3 = $mk(['organizer_id' => $uid['maria.santos'], 'room_id' => 102, 'schedule_title' => 'IT6201 - Data Communications 1', 'schedule_description' => 'Data communications fundamentals.', 'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end, 'start_time' => '08:00', 'end_time' => '09:30', 'days' => [1, 3, 5], 'section' => 'BSIT-2A', 'admin_confirmed' => 1, 'organizer_ids' => [$uid['jose.reyes']]], '2026-12-01 11:00:00');
$s4 = $mk(['organizer_id' => $uid['jose.reyes'], 'room_id' => 103, 'schedule_title' => 'CS6301 - Logic Design & Digital Circuits', 'schedule_description' => 'Logic gates, circuits and digital design.', 'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end, 'start_time' => '10:00', 'end_time' => '11:30', 'days' => [2, 4], 'section' => 'BSIT-3A', 'admin_confirmed' => 1], '2026-12-01 12:00:00');
$s5 = $mk(['organizer_id' => $uid['katrina.lim'], 'room_id' => 101, 'schedule_title' => 'IT6200 - Introduction to HCI', 'schedule_description' => 'Human-computer interaction basics.', 'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end, 'start_time' => '13:00', 'end_time' => '14:30', 'days' => [1, 3], 'section' => 'BSIT-1A', 'admin_confirmed' => 1, 'organizer_text' => 'MS. LIM'], '2026-12-02 09:00:00');
$s6 = $mk(['organizer_id' => $uid['paolo.garcia'], 'room_id' => 201, 'schedule_title' => 'ITE6101 - Computer Fundamentals', 'schedule_description' => 'Computer fundamentals for first years.', 'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end, 'start_time' => '07:30', 'end_time' => '09:00', 'days' => [2, 5], 'section' => 'BSIT-1A', 'admin_confirmed' => 0], '2026-12-02 10:00:00');
$s7 = $mk(['organizer_id' => $uid['maria.santos'], 'room_id' => 202, 'schedule_title' => 'CS6206 - Principles of Operating Systems', 'schedule_description' => 'Operating system concepts and processes.', 'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end, 'start_time' => '15:00', 'end_time' => '16:30', 'days' => [3, 5], 'section' => 'BSIT-3A', 'admin_confirmed' => 0], '2026-12-02 11:00:00');
$s8 = $mk(['organizer_id' => $uid['jose.reyes'], 'room_id' => 101, 'schedule_title' => 'IT6398 - Capstone Project 1', 'schedule_description' => 'Capstone supervision and consultations.', 'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end, 'start_time' => '09:00', 'end_time' => '12:00', 'days' => [6], 'section' => 'BSIT-4A', 'admin_confirmed' => 1, 'organizer_ids' => [$uid['maria.santos']]], '2026-12-03 09:00:00');
$s9 = $mk(['organizer_id' => $uid['katrina.lim'], 'room_id' => 103, 'schedule_title' => 'Programming 2 - Laboratory', 'schedule_description' => 'Hands-on programming laboratory.', 'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end, 'start_time' => '15:00', 'end_time' => '17:00', 'days' => [1, 4], 'section' => 'BSIT-2A', 'admin_confirmed' => 1], '2026-12-03 10:00:00');
$s10 = $mk(['organizer_id' => $uid['ramon.villanueva'], 'room_id' => 201, 'schedule_title' => 'Faculty Meeting', 'schedule_description' => 'Monthly IT faculty meeting.', 'recurrence_type' => 'monthly', 'start_date' => '2026-12-11', 'end_date' => $end, 'start_time' => '16:00', 'end_time' => '17:00', 'admin_confirmed' => 1], '2026-12-03 11:00:00');
$s11 = $mk(['organizer_id' => $uid['paolo.garcia'], 'room_id' => 103, 'schedule_title' => 'Python Bootcamp', 'schedule_description' => 'Five-day Python crash course.', 'recurrence_type' => 'daily', 'start_date' => '2026-12-14', 'end_date' => '2026-12-18', 'start_time' => '09:00', 'end_time' => '12:00', 'admin_confirmed' => 1], '2026-12-03 12:00:00');

// One-time events.
$s13 = $mk(['organizer_id' => $uid['angela.cruz'], 'room_id' => 202, 'schedule_title' => 'Student Council Assembly', 'schedule_description' => 'End-of-term student council assembly.', 'recurrence_type' => 'one_time', 'start_date' => '2026-12-18', 'end_date' => null, 'start_time' => '14:00', 'end_time' => '16:00', 'admin_confirmed' => 1], '2026-12-04 09:00:00');
$s14 = $mk(['organizer_id' => $uid['maria.santos'], 'room_id' => 101, 'schedule_title' => 'Midterm Examinations - Programming 1', 'schedule_description' => 'Midterm exam, BSIT-1A.', 'recurrence_type' => 'one_time', 'start_date' => '2027-01-12', 'end_date' => null, 'start_time' => '08:00', 'end_time' => '11:00', 'section' => 'BSIT-1A', 'admin_confirmed' => 1], '2026-12-04 10:00:00');
$s15 = $mk(['organizer_id' => $uid['jose.reyes'], 'room_id' => 102, 'schedule_title' => 'Final Examinations - Database Systems', 'schedule_description' => 'Final exam, BSIT-2A.', 'recurrence_type' => 'one_time', 'start_date' => '2027-01-26', 'end_date' => null, 'start_time' => '08:00', 'end_time' => '11:00', 'section' => 'BSIT-2A', 'admin_confirmed' => 1], '2026-12-04 11:00:00');
$s16 = $mk(['organizer_id' => $uid['angela.cruz'], 'room_id' => 201, 'schedule_title' => 'Christmas Party - IT Department', 'schedule_description' => 'IT department Christmas party.', 'recurrence_type' => 'one_time', 'start_date' => '2026-12-19', 'end_date' => null, 'start_time' => '18:00', 'end_time' => '21:00', 'admin_confirmed' => 1], '2026-12-04 12:00:00');
$s17 = $mk(['organizer_id' => $uid['paolo.garcia'], 'room_id' => 202, 'schedule_title' => 'Thesis Defense - Batch 2026', 'schedule_description' => 'Thesis defense panel for Batch 2026.', 'recurrence_type' => 'one_time', 'start_date' => '2027-01-15', 'end_date' => null, 'start_time' => '09:00', 'end_time' => '12:00', 'admin_confirmed' => 0], '2026-12-04 13:00:00');
// Archived, from before the sample term.
$s18 = $mk(['organizer_id' => $uid['jose.reyes'], 'room_id' => 101, 'schedule_title' => 'Old - IT Week 2025', 'schedule_description' => 'Last year\'s IT Week, kept for the record.', 'recurrence_type' => 'one_time', 'start_date' => '2026-11-20', 'end_date' => null, 'start_time' => '09:00', 'end_time' => '12:00', 'schedule_status' => 'archived', 'admin_confirmed' => 1], '2026-12-04 14:00:00');

// A cancelled schedule: created, then cancelled the way the app does it
// (status + future occurrences removed).
$s12 = $mk(['organizer_id' => $uid['katrina.lim'], 'room_id' => 102, 'schedule_title' => 'IT6205 - Web Development', 'schedule_description' => 'Cancelled — the instructor went on leave.', 'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end, 'start_time' => '13:00', 'end_time' => '14:30', 'days' => [2, 4], 'section' => 'BSIT-2A', 'admin_confirmed' => 1], '2026-12-02 12:00:00');
$schedules->setStatus($s12, 'cancelled');
$occurrences->deleteFutureForSchedule($s12, date('Y-m-d'));
$created['occurrences'] = array_values(array_filter(
    $created['occurrences'],
    fn ($oid) => $db->one('SELECT occurrence_id FROM tblScheduleOccurrences WHERE occurrence_id = ?', [$oid]) !== null
));

// --- Exceptions: moved, skipped, modified -----------------------------------
$mkEx = function (array $ex) use ($exceptions, $schedules, $recurrence, $db, &$created): void {
    // Idempotent: skip a (schedule, date) pair that already has one.
    $existing = $db->one(
        'SELECT exception_id FROM tblScheduleExceptions WHERE schedule_id = ? AND original_date = ?',
        [(int) $ex['schedule_id'], $ex['original_date']]
    );
    if ($existing) {
        $created['exceptions'][] = (int) $existing['exception_id'];
        return;
    }
    $id = $exceptions->create($ex);
    $created['exceptions'][] = $id;
    // Regenerate so the exception takes effect in the occurrence list.
    $recurrence->generate($schedules->find((int) $ex['schedule_id']));
};
$mkEx(['schedule_id' => $s3, 'original_date' => '2026-12-14', 'exception_type' => 'moved', 'new_date' => '2026-12-15', 'new_room_id' => 103, 'new_start_time' => '08:00', 'new_end_time' => '09:30', 'exception_reason' => 'Room 102 repainting', 'created_by' => $adminId]);
$mkEx(['schedule_id' => $s4, 'original_date' => '2026-12-24', 'exception_type' => 'skipped', 'new_date' => null, 'new_room_id' => null, 'new_start_time' => null, 'new_end_time' => null, 'exception_reason' => 'Christmas break', 'created_by' => $adminId]);
$mkEx(['schedule_id' => $s5, 'original_date' => '2026-12-16', 'exception_type' => 'modified', 'new_date' => null, 'new_room_id' => null, 'new_start_time' => '14:00', 'new_end_time' => '15:30', 'exception_reason' => 'Guest lecturer', 'created_by' => $adminId]);
$mkEx(['schedule_id' => $s8, 'original_date' => '2027-01-09', 'exception_type' => 'moved', 'new_date' => null, 'new_room_id' => 201, 'new_start_time' => '13:00', 'new_end_time' => '16:00', 'exception_reason' => 'Room 101 reserved for exams', 'created_by' => $adminId]);

// Re-collect occurrence ids after the regenerations above.
$created['occurrences'] = array_map(
    fn ($r) => (int) $r['occurrence_id'],
    $db->all('SELECT occurrence_id FROM tblScheduleOccurrences WHERE schedule_id IN (' . implode(',', array_map('intval', $created['schedules'])) . ') ORDER BY occurrence_date')
);

// Cancel individual occurrences (not the whole schedule).
$cancelOcc = function (int $scheduleId, string $date) use ($db, $occurrences): void {
    $row = $db->one(
        'SELECT occurrence_id FROM tblScheduleOccurrences WHERE schedule_id = ? AND occurrence_date = ?',
        [$scheduleId, $date]
    );
    if ($row) {
        $occurrences->setStatus((int) $row['occurrence_id'], 'cancelled');
    }
};
$cancelOcc($s3, '2026-12-09'); // Data Comm, Wed Dec 9 — instructor on leave
$cancelOcc($s5, '2027-01-13'); // HCI, Wed Jan 13 — room maintenance
$cancelOcc($s9, '2026-12-10'); // Programming 2 lab, Thu Dec 10

// --- Bulk upload groups -----------------------------------------------------
if ($hasBatches) {
    $mkBatchSchedule = function (int $batchId, array $s, string $createdAt) use ($schedules, $recurrence, $db, &$created): int {
        $s['batch_id'] = $batchId;
        // Idempotent: a re-run finds the schedule by title and reuses it.
        $existing = $db->one('SELECT schedule_id FROM tblSchedules WHERE schedule_title = ?', [$s['schedule_title']]);
        if ($existing) {
            $id = (int) $existing['schedule_id'];
        } else {
            $id = $schedules->create($s);
            $recurrence->generate($schedules->find($id));
            $db->run('UPDATE tblSchedules SET created_at = ? WHERE schedule_id = ?', [$createdAt, $id]);
        }
        $created['schedules'][] = $id;
        $created['occurrences'] = array_merge(
            $created['occurrences'],
            array_map(fn ($r) => (int) $r['occurrence_id'], $db->all(
                'SELECT occurrence_id FROM tblScheduleOccurrences WHERE schedule_id = ? ORDER BY occurrence_date', [$id]
            ))
        );
        return $id;
    };
    // Idempotent: a re-run finds the batch by filename and reuses it.
    $mkBatch = function (array $data, string $createdAt) use ($batches, $db, &$created): int {
        $row = $db->one('SELECT batch_id FROM tblScheduleBatches WHERE source_filename = ?', [$data['source_filename']]);
        if ($row) {
            $id = (int) $row['batch_id'];
        } else {
            $id = $batches->create($data);
            $db->run('UPDATE tblScheduleBatches SET created_at = ? WHERE batch_id = ?', [$createdAt, $id]);
        }
        $created['batches'][] = $id;
        return $id;
    };
    // Group 1: admin upload, instructor text + a matched organizer account.
    $b1 = $mkBatch(['uploaded_by' => $adminId, 'source_filename' => 'ABANILLA-loading-26271-v1.xlsx', 'instructor_name' => 'MS. ABANILLA'], '2026-12-02 13:00:00');
    $batch1 = [
        ['schedule_title' => 'COMP FUND - Computer Fundamentals', 'room_id' => 101, 'start_time' => '07:30', 'end_time' => '10:00', 'days' => [1, 4], 'section' => 'BSIT-1A', 'admin_confirmed' => 1],
        ['schedule_title' => 'LD & DCC - Logic Design', 'room_id' => 102, 'start_time' => '10:00', 'end_time' => '12:30', 'days' => [1, 4], 'section' => 'BSIT-3A', 'admin_confirmed' => 1],
        ['schedule_title' => 'DATA COMM 1 - Data Communications', 'room_id' => 103, 'start_time' => '07:30', 'end_time' => '10:00', 'days' => [2, 5], 'section' => 'BSIT-2A', 'admin_confirmed' => 1],
        ['schedule_title' => 'INTRO TO HCI - Human Computer Interaction', 'room_id' => 201, 'start_time' => '10:00', 'end_time' => '12:00', 'days' => [2, 5], 'section' => 'BSIT-1A', 'admin_confirmed' => 1],
        ['schedule_title' => 'IT CAPSTONE PROJ 1 - Capstone Project 1', 'room_id' => 202, 'start_time' => '15:00', 'end_time' => '16:30', 'days' => [2, 5], 'section' => 'BSIT-4A', 'admin_confirmed' => 0],
    ];
    foreach ($batch1 as $row) {
        $mkBatchSchedule($b1, array_merge($row, [
            'organizer_id' => $adminId, 'schedule_description' => 'Bulk upload from ABANILLA-loading-26271-v1.xlsx.',
            'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end,
            'organizer_text' => 'MS. ABANILLA', 'organizer_ids' => [$uid['maria.santos']],
        ]), '2026-12-02 13:00:00');
    }
    // Group 2: teacher upload, everything still waiting for confirmation.
    $b2 = $mkBatch(['uploaded_by' => $uid['jose.reyes'], 'source_filename' => 'REYES-loading-26271-v1.xlsx', 'instructor_name' => 'jose.reyes'], '2026-12-03 14:00:00');
    $batch2 = [
        ['schedule_title' => 'IT6202 - Networking 1', 'room_id' => 101, 'start_time' => '09:00', 'end_time' => '10:30', 'days' => [1, 3], 'section' => 'BSIT-2A'],
        ['schedule_title' => 'IT6203 - Operating Systems', 'room_id' => 102, 'start_time' => '13:00', 'end_time' => '14:30', 'days' => [2, 4], 'section' => 'BSIT-3A'],
        ['schedule_title' => 'IT6204 - Software Engineering', 'room_id' => 103, 'start_time' => '10:00', 'end_time' => '12:00', 'days' => [5], 'section' => 'BSIT-3A'],
    ];
    foreach ($batch2 as $row) {
        $mkBatchSchedule($b2, array_merge($row, [
            'organizer_id' => $uid['jose.reyes'], 'schedule_description' => 'Bulk upload from REYES-loading-26271-v1.xlsx.',
            'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end, 'admin_confirmed' => 0,
        ]), '2026-12-03 14:00:00');
    }
    // Group 3: admin upload with one skipped row waiting on a room.
    $skipped = null;
    if ($hasSkipped) {
        $skipped = json_encode([[
            'kind' => 'missing_room', 'title' => 'IT6209 - Mobile App Development',
            'subject_code' => 'IT6209', 'section' => 'BSIT-2A', 'section_note' => null,
            'days' => [5], 'days_label' => 'Fri', 'start_time' => '13:00', 'end_time' => '14:30',
            'room_name' => 'SLAB 2',
            'reason' => "Room 'SLAB 2' does not exist in the system — import its floor map or create the room first.",
            'source' => 'Fri 13:00–14:30 · IT6209 - SLAB 2',
        ]]);
    }
    $b3 = $mkBatch(['uploaded_by' => $adminId, 'source_filename' => 'LIM-loading-26271-v1.xlsx', 'instructor_name' => 'MS. LIM', 'skipped_json' => $skipped], '2026-12-04 09:00:00');
    $batch3 = [
        ['schedule_title' => 'IT6207 - Multimedia Systems', 'room_id' => 101, 'start_time' => '10:00', 'end_time' => '11:30', 'days' => [1, 3], 'section' => 'BSIT-2A'],
        ['schedule_title' => 'IT6208 - E-Commerce', 'room_id' => 102, 'start_time' => '15:00', 'end_time' => '16:30', 'days' => [2, 4], 'section' => 'BSIT-2A'],
    ];
    foreach ($batch3 as $row) {
        $mkBatchSchedule($b3, array_merge($row, [
            'organizer_id' => $adminId, 'schedule_description' => 'Bulk upload from LIM-loading-26271-v1.xlsx.',
            'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end,
            'organizer_text' => 'MS. LIM', 'admin_confirmed' => 1,
        ]), '2026-12-04 09:00:00');
    }
    // Group 4 (round 43): teacher upload, half confirmed, half waiting —
    // so the group page shows a mix and the Confirm all button has work.
    $b4 = $mkBatch(['uploaded_by' => $uid['paolo.garcia'], 'source_filename' => 'GARCIA-loading-26272-v1.xlsx', 'instructor_name' => 'paolo.garcia'], '2026-12-04 15:00:00');
    $batch4 = [
        ['schedule_title' => 'ITE6211 - Systems Analysis and Design', 'room_id' => 101, 'start_time' => '08:00', 'end_time' => '09:30', 'days' => [1, 4], 'section' => 'BSIT-2A'],
        ['schedule_title' => 'IT6212 - Information Management', 'room_id' => 102, 'start_time' => '09:30', 'end_time' => '11:00', 'days' => [2, 5], 'section' => 'BSIT-2A'],
        ['schedule_title' => 'CS6213 - Computer Networks', 'room_id' => 103, 'start_time' => '13:00', 'end_time' => '14:30', 'days' => [1, 3], 'section' => 'BSIT-3A'],
        ['schedule_title' => 'IT6214 - Mobile Computing', 'room_id' => 201, 'start_time' => '15:00', 'end_time' => '16:30', 'days' => [2, 4], 'section' => 'BSIT-3A'],
    ];
    foreach ($batch4 as $i => $row) {
        $mkBatchSchedule($b4, array_merge($row, [
            'organizer_id' => $uid['paolo.garcia'], 'schedule_description' => 'Bulk upload from GARCIA-loading-26272-v1.xlsx.',
            'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end, 'admin_confirmed' => $i < 2 ? 1 : 0,
        ]), '2026-12-04 15:00:00');
    }
    // Group 5 (round 43): admin upload for MS. SANTOS — the last-name match
    // lists maria.santos as an organizer account, like a real upload would.
    $b5 = $mkBatch(['uploaded_by' => $adminId, 'source_filename' => 'SANTOS-loading-26272-v1.xlsx', 'instructor_name' => 'MS. SANTOS'], '2026-12-04 16:00:00');
    $batch5 = [
        ['schedule_title' => 'CS6215 - Software Engineering 2', 'room_id' => 202, 'start_time' => '10:00', 'end_time' => '11:30', 'days' => [1, 3], 'section' => 'BSIT-3A'],
        ['schedule_title' => 'ITE6216 - IT Project Management', 'room_id' => 101, 'start_time' => '13:00', 'end_time' => '14:30', 'days' => [2, 4], 'section' => 'BSIT-4A'],
        ['schedule_title' => 'IT6217 - Advanced Database Systems', 'room_id' => 103, 'start_time' => '09:00', 'end_time' => '12:00', 'days' => [5], 'section' => 'BSIT-3A'],
    ];
    foreach ($batch5 as $row) {
        $mkBatchSchedule($b5, array_merge($row, [
            'organizer_id' => $adminId, 'schedule_description' => 'Bulk upload from SANTOS-loading-26272-v1.xlsx.',
            'recurrence_type' => 'weekly', 'start_date' => $dec, 'end_date' => $end,
            'organizer_text' => 'MS. SANTOS', 'organizer_ids' => [$uid['maria.santos']], 'admin_confirmed' => 1,
        ]), '2026-12-04 16:00:00');
    }
}

// --- Sample notifications ---------------------------------------------------
if ($hasNotif) {
    $mkNotif = function (int $userId, string $type, string $title, string $body, string $link, ?int $scheduleId, string $createdAt, bool $read = false) use ($notif, $db, &$created): void {
        // Idempotent: a (user, type, title) that already exists is reused.
        $existing = $db->one(
            'SELECT notification_id FROM tblNotifications WHERE user_id = ? AND type = ? AND title = ?',
            [$userId, $type, $title]
        );
        if ($existing) {
            $created['notifications'][] = (int) $existing['notification_id'];
            return;
        }
        $notif->notify($userId, $type, $title, $body, $link, $scheduleId);
        $row = $db->one(
            'SELECT notification_id FROM tblNotifications WHERE user_id = ? AND type = ? AND title = ? ORDER BY notification_id DESC LIMIT 1',
            [$userId, $type, $title]
        );
        if ($row) {
            $id = (int) $row['notification_id'];
            $db->run(
                'UPDATE tblNotifications SET created_at = ?, is_read = ? WHERE notification_id = ?',
                [$createdAt, $read ? 1 : 0, $id]
            );
            $created['notifications'][] = $id;
        }
    };
    $mkNotif($adminId, 'schedule_created', 'New schedule: "Thesis Defense - Batch 2026"',
        "Room 202 · Fri, Jan 15 · 9:00 AM–12:00 PM · by paolo.garcia · awaiting confirmation",
        'schedules/' . $s17, $s17, '2026-12-04 13:00:00');
    $mkNotif($adminId, 'batch_created', '3 new schedule(s) awaiting confirmation',
        '3 schedule(s) from REYES-loading-26271-v1.xlsx were uploaded by jose.reyes and are waiting for an admin to confirm them.',
        'batches/' . ($b2 ?? 0), null, '2026-12-03 14:00:00');
    $mkNotif(2, 'schedule_confirmed', 'Schedule confirmed: "IT Department Meeting"',
        'Room 101 · Mon · 9:00 AM–10:30 AM', 'schedules/25', 25, '2026-12-03 10:00:00', true);
    $mkNotif(2, 'schedule_moved', 'Schedule changed: "IT6201 - Data Communications 1"',
        "Moved: Dec 14, 2026 → Dec 15, 2026 · Room 103 · 8:00 AM–9:30 AM (Room 102 repainting)",
        'schedules/' . $s3, $s3, '2026-12-04 10:00:00');
    $mkNotif($uid['maria.santos'], 'schedule_confirmed', 'Schedule confirmed: "IT6201 - Data Communications 1"',
        'Room 102 · Mon, Wed, Fri · 8:00 AM–9:30 AM', 'schedules/' . $s3, $s3, '2026-12-03 11:00:00');
    $mkNotif($uid['maria.santos'], 'batch_confirmed', '5 schedule(s) confirmed',
        '5 schedule(s) from ABANILLA-loading-26271-v1.xlsx were confirmed by an admin.',
        'batches/' . ($b1 ?? 0), null, '2026-12-03 12:00:00');
    // Seven more (round 43): one of every kind the bell can show.
    if (isset($b4)) {
        $mkNotif($adminId, 'batch_created', '4 new schedule(s) awaiting confirmation',
            '4 schedule(s) from GARCIA-loading-26272-v1.xlsx were uploaded by paolo.garcia and are waiting for an admin to confirm them.',
            'batches/' . $b4, null, '2026-12-04 15:00:00');
    }
    $mkNotif($uid['katrina.lim'], 'schedule_cancelled', 'Schedule cancelled: "IT6205 - Web Development"',
        'Room 102 · Tue, Thu · 1:00 PM–2:30 PM',
        'schedules/' . $s12, $s12, '2026-12-04 11:00:00');
    $mkNotif($uid['maria.santos'], 'schedule_moved', 'Schedule changed: "IT6398 - Capstone Project 1"',
        'Moved: Jan 9, 2027 → Jan 9, 2027 · Room 201 · 1:00 PM–4:00 PM (Room 101 reserved for exams)',
        'schedules/' . $s8, $s8, '2026-12-04 12:00:00');
    $mkNotif($uid['angela.cruz'], 'schedule_confirmed', 'Schedule confirmed: "Student Council Assembly"',
        'Room 202 · Fri, Dec 18 · 2:00 PM–4:00 PM',
        'schedules/' . $s13, $s13, '2026-12-04 14:00:00');
    $mkNotif(2, 'schedule_edited', 'Schedule edited: "CS6301 - Logic Design & Digital Circuits"',
        'Changed: Time: 9:00 AM–10:30 AM → 10:00 AM–11:30 AM',
        'schedules/' . $s4, $s4, '2026-12-04 09:00:00', true);
    if (isset($b5)) {
        $mkNotif($uid['ramon.villanueva'], 'batch_confirmed', '3 schedule(s) confirmed',
            '3 schedule(s) from SANTOS-loading-26272-v1.xlsx were confirmed by an admin.',
            'batches/' . $b5, null, '2026-12-04 16:00:00');
    }
    $mkNotif($adminId, 'schedule_deleted', 'Schedule deleted: "Draft - Room Booking"',
        'Room 103 · Tue · 2:00 PM–3:00 PM · by jdoe',
        'schedules', null, '2026-12-03 16:00:00', true);
}

// Re-collect every occurrence id for the sample schedules, so the dump
// holds the full set on a re-run too (where the batch schedules were only
// loaded, not created, above).
if ($created['schedules']) {
    $created['occurrences'] = array_map(
        fn ($r) => (int) $r['occurrence_id'],
        $db->all('SELECT occurrence_id FROM tblScheduleOccurrences WHERE schedule_id IN (' . implode(',', array_map('intval', $created['schedules'])) . ') ORDER BY occurrence_date')
    );
}

// Collect the schedule-day and organizer-link ids for the SQL dump.
$created['days'] = array_map(
    fn ($r) => (int) $r['schedule_day_id'],
    $db->all('SELECT schedule_day_id FROM tblScheduleDays WHERE schedule_id IN (' . implode(',', array_map('intval', $created['schedules'])) . ')')
);
$created['organizers'] = array_map(
    fn ($r) => (int) $r['schedule_organizer_id'],
    $db->all('SELECT schedule_organizer_id FROM tblScheduleOrganizers WHERE schedule_id IN (' . implode(',', array_map('intval', $created['schedules'])) . ')')
);
foreach (['users', 'schedules', 'days', 'organizers', 'batches', 'exceptions', 'occurrences', 'notifications'] as $k) {
    $created[$k] = array_values(array_unique($created[$k]));
}

// --- SQL dump (same rows, for a database this script cannot reach) ----------
$dump = $root . '/database/sample_data.sql';
$dumpTables = [
    'tblUsers' => ['user_id', $created['users']],
    'tblScheduleBatches' => ['batch_id', $created['batches']],
    'tblSchedules' => ['schedule_id', $created['schedules']],
    'tblScheduleDays' => ['schedule_day_id', $created['days']],
    'tblScheduleOrganizers' => ['schedule_organizer_id', $created['organizers']],
    'tblScheduleExceptions' => ['exception_id', $created['exceptions']],
    'tblScheduleOccurrences' => ['occurrence_id', $created['occurrences']],
    'tblNotifications' => ['notification_id', $created['notifications']],
];
$out = "-- Ultimate sample data (rounds 40 + 43) — the same rows database/seed_sample.php creates.\n"
    . "-- Import once, on a database that already has the base seed (users 1-5,\n"
    . "-- schedules 25-27, the three floor maps with all 35 rooms). Re-importing will fail on\n"
    . "-- duplicate primary keys. Each INSERT below is one statement, so it can\n"
    . "-- be pasted one at a time into the Bot-Hosting query editor.\n\n";
$sqlVal = function ($v): string {
    if ($v === null) return 'NULL';
    if (is_int($v) || is_float($v)) return (string) $v;
    return "'" . str_replace("'", "''", (string) $v) . "'";
};
foreach ($dumpTables as $table => [$pk, $ids]) {
    if (!$ids) continue;
    $rows = $db->all(
        'SELECT * FROM ' . $table . ' WHERE ' . $pk . ' IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY ' . $pk
    );
    if (!$rows) continue;
    $cols = array_keys($rows[0]);
    $out .= '-- ' . $table . ' (' . count($rows) . ' rows)' . "\n";
    foreach (array_chunk($rows, 100) as $chunk) {
        $out .= 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES' . "\n";
        $lines = [];
        foreach ($chunk as $row) {
            $lines[] = '  (' . implode(', ', array_map($sqlVal, array_values($row))) . ')';
        }
        $out .= implode(",\n", $lines) . ";\n";
    }
    $out .= "\n";
}
file_put_contents($dump, $out);

// --- Summary ------------------------------------------------------------------
echo "Sample data seeded.\n";
echo '  Users:         ' . count($created['users']) . " (maria.santos, jose.reyes, katrina.lim, paolo.garcia, miguel.torres, sofia.mendoza, carlo.aquino, angela.cruz, ramon.villanueva — all password123)\n";
echo '  Schedules:     ' . count($created['schedules']) . " (Dec 4, 2026 - Jan 29, 2027; includes 1 cancelled, 1 archived, 9 unconfirmed)\n";
echo '  Occurrences:   ' . count($created['occurrences']) . " (4 moved/skipped/modified exceptions, 3 cancelled occurrences)\n";
echo '  Bulk groups:   ' . count($created['batches']) . " (ABANILLA 5 schedules, REYES 3 unconfirmed, LIM 2 + 1 skipped row, GARCIA 4 half-confirmed, SANTOS 3 with maria.santos as organizer)\n";
echo '  Notifications: ' . count($created['notifications']) . "\n";
echo '  SQL dump:      database/sample_data.sql (' . number_format(filesize($dump)) . " bytes)\n";
if ($warnings) {
    echo "Warnings:\n";
    foreach ($warnings as $w) echo '  - ' . $w . "\n";
}
echo "Look at the admin dashboard (/admin), the Schedules page, and the Bulk uploads page — and log in as jdoe or maria.santos to see the bell.\n";

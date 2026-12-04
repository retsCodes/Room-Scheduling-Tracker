<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\XlsxReader;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\ScheduleBatch;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\BulkScheduleParser;
use App\Services\BulkUploadTemplate;
use App\Services\RecurrenceService;

// Bulk schedule uploads (round 26): an admin or teacher uploads a faculty
// loading form (.xlsx) and the system converts it into weekly lecture
// schedules, grouped as one batch. The flow is upload -> preview (what
// will be created, and what could not be read) -> confirm -> batch page.
final class BulkScheduleController
{
    private const SESSION_KEY = 'bulk_preview';
    private const MAX_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private Database $db,
        private ScheduleBatch $batches,
        private Schedule $schedules,
        private Room $rooms,
        private RecurrenceService $recurrence,
        private AvailabilityService $availability,
        private User $users
    ) {}

    public function index(): void
    {
        Auth::requireLogin();
        view('batches/index', [
            'title' => 'Bulk uploads',
            'batches' => $this->batches->allForUser(Auth::id(), Auth::isAdmin()),
        ]);
    }

    public function uploadForm(): void
    {
        Auth::requireCanBook();
        view('batches/upload', ['title' => 'Bulk upload schedules']);
    }

    // Blank faculty loading form, built in the same layout the bulk upload
    // reads, so an admin can fill it in and upload it as-is.
    public function template(): void
    {
        Auth::requireCanBook();
        try {
            $bytes = BulkUploadTemplate::build();
        } catch (\Throwable $e) {
            flash('error', 'Could not build the template file: ' . $e->getMessage());
            redirect('batches/upload');
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="faculty-loading-form-template.xlsx"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }

    public function parse(): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('batches/upload');
        }
        $file = $_FILES['excel'] ?? null;
        $error = $this->fileError($file);
        if ($error !== null) {
            flash('error', $error);
            redirect('batches/upload');
        }
        $tmp = $file['tmp_name'];
        try {
            $sheets = XlsxReader::readAll($tmp);
            $rooms = $this->rooms->all(null, true);
            $result = (new BulkScheduleParser($rooms))->parse($sheets);
        } catch (\Throwable $e) {
            flash('error', 'Could not read the Excel file: ' . $e->getMessage());
            redirect('batches/upload');
        }
        $_SESSION[self::SESSION_KEY] = [
            'filename' => basename((string) $file['name']),
            'instructor' => $result['instructor'],
            'effectivity_date' => $result['effectivity_date'],
            'rows' => $result['rows'],
            'skipped' => $result['skipped'],
        ];
        redirect('batches/preview');
    }

    public function preview(): void
    {
        Auth::requireCanBook();
        $preview = $_SESSION[self::SESSION_KEY] ?? null;
        if ($preview === null) {
            flash('error', 'Upload an Excel file first.');
            redirect('batches/upload');
        }
        view('batches/preview', [
            'title' => 'Preview bulk upload',
            'preview' => $preview,
            'organizer' => $this->resolveOrganizer($preview['instructor'] ?? null),
            'startDate' => $preview['effectivity_date'] ?? date('Y-m-d'),
        ]);
    }

    public function confirm(): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('batches/upload');
        }
        $preview = $_SESSION[self::SESSION_KEY] ?? null;
        if ($preview === null || empty($preview['rows'])) {
            flash('error', 'Nothing to create — upload an Excel file first.');
            redirect('batches/upload');
        }
        $organizer = $this->resolveOrganizer($preview['instructor'] ?? null);
        $startDate = $preview['effectivity_date'] ?? date('Y-m-d');
        $filename = (string) $preview['filename'];
        $this->db->begin();
        try {
            $batchId = $this->batches->create([
                'uploaded_by' => Auth::id(),
                'source_filename' => $filename,
                'instructor_name' => $organizer['display'],
            ]);
            $created = 0;
            $conflictCount = 0;
            foreach ($preview['rows'] as $row) {
                $data = [
                    'organizer_id' => $organizer['organizer_id'],
                    'organizer_text' => $organizer['organizer_text'],
                    'organizer_ids' => $organizer['organizer_ids'],
                    'room_id' => (int) $row['room_id'],
                    'schedule_title' => (string) $row['title'],
                    'schedule_description' => 'Bulk upload from ' . $filename,
                    'section' => $row['section'] ?? null,
                    'recurrence_type' => 'weekly',
                    'start_date' => $startDate,
                    'end_date' => null,
                    'start_time' => (string) $row['start_time'],
                    'end_time' => (string) $row['end_time'],
                    'schedule_status' => 'active',
                    'days' => $row['days'],
                    'batch_id' => $batchId,
                ];
                // Check conflicts over the same 90-day window generate()
                // will materialise, so the count matches what gets created.
                $from = new \DateTimeImmutable($startDate);
                $to = $from->modify('+' . (RecurrenceService::GENERATION_DAYS - 1) . ' days');
                $dates = $this->recurrence->datesFor(
                    $data + ['schedule_id' => 0],
                    $from,
                    $to
                );
                $conflictCount += count($this->availability->checkSeries($data, $dates));
                $id = $this->schedules->create($data);
                $this->recurrence->generate($this->schedules->find($id));
                $created++;
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            flash('error', 'Could not create the schedules: ' . $e->getMessage());
            redirect('batches/preview');
        }
        unset($_SESSION[self::SESSION_KEY]);
        $msg = 'Created ' . $created . ' schedule(s) from ' . $filename . '.';
        if (!empty($preview['skipped'])) {
            $msg .= ' ' . count($preview['skipped']) . ' row(s) were skipped.';
        }
        if ($conflictCount > 0) {
            $msg .= ' ' . $conflictCount . ' occurrence(s) overlap existing bookings — an admin can confirm which one goes ahead.';
        }
        flash('success', $msg);
        redirect('batches/' . $batchId);
    }

    public function show(int $id): void
    {
        Auth::requireLogin();
        $batch = $this->batches->find($id);
        if ($batch === null) {
            flash('error', 'Upload group not found.');
            redirect('batches');
        }
        if (!$this->batches->canView($batch, Auth::id(), Auth::isAdmin())) {
            flash('error', 'You cannot view this upload group.');
            redirect('batches');
        }
        $schedules = $this->schedules->all(['batch_id' => $id]);
        $canEdit = [];
        foreach ($schedules as $s) {
            $canEdit[(int) $s['schedule_id']] = Auth::isAdmin()
                || (int) $s['organizer_id'] === Auth::id()
                || in_array(Auth::id(), $this->schedules->organizerUserIds((int) $s['schedule_id']), true);
        }
        view('batches/show', [
            'title' => 'Upload: ' . $batch['source_filename'],
            'batch' => $batch,
            'schedules' => $schedules,
            'canManage' => $this->batches->canManage($batch, Auth::id(), Auth::isAdmin()),
            'canEdit' => $canEdit,
        ]);
    }

    public function destroy(int $id): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('batches');
        }
        $batch = $this->batches->find($id);
        if ($batch === null) {
            flash('error', 'Upload group not found.');
            redirect('batches');
        }
        if (!$this->batches->canManage($batch, Auth::id(), Auth::isAdmin())) {
            flash('error', 'Only the uploader or an admin can delete a whole group.');
            redirect('batches/' . $id);
        }
        $count = $this->batches->countSchedules($id);
        $this->db->begin();
        try {
            foreach ($this->schedules->all(['batch_id' => $id]) as $schedule) {
                $this->schedules->delete((int) $schedule['schedule_id']);
            }
            $this->batches->delete($id);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            flash('error', 'Could not delete the group: ' . $e->getMessage());
            redirect('batches/' . $id);
        }
        flash('success', 'Deleted the group and its ' . $count . ' schedule(s).');
        redirect('batches');
    }

    // Take one schedule out of the group (the schedule itself stays).
    public function remove(int $batchId, int $scheduleId): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('batches');
        }
        $batch = $this->batches->find($batchId);
        if ($batch === null) {
            flash('error', 'Upload group not found.');
            redirect('batches');
        }
        if (!$this->batches->canManage($batch, Auth::id(), Auth::isAdmin())) {
            flash('error', 'Only the uploader or an admin can remove a schedule from the group.');
            redirect('batches/' . $batchId);
        }
        $schedule = $this->schedules->find($scheduleId);
        if ($schedule === null || (int) ($schedule['batch_id'] ?? 0) !== $batchId) {
            flash('error', 'That schedule is not in this group.');
            redirect('batches/' . $batchId);
        }
        $this->schedules->setBatch($scheduleId, null);
        flash('success', 'Removed "' . $schedule['schedule_title'] . '" from the group. The schedule itself was kept.');
        redirect('batches/' . $batchId);
    }

    private function fileError(?array $file): ?string
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return 'Choose an Excel (.xlsx) file to upload.';
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return 'The file could not be uploaded. Try again.';
        }
        if (($file['size'] ?? 0) > self::MAX_BYTES) {
            return 'The file is too large (max 5 MB).';
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            return 'Only .xlsx files are supported.';
        }
        if (!is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            return 'The file could not be uploaded. Try again.';
        }
        return null;
    }

    // Who the created schedules belong to. A teacher uploading their own
    // load is the organizer (the file's instructor cell is ignored). An
    // admin uploading someone else's load uses the file's instructor name
    // as the organizer text, and the matching account, if one exists, is
    // listed as an organizer so it can manage the schedules.
    private function resolveOrganizer(?string $fileInstructor): array
    {
        $me = Auth::user();
        if (!Auth::isAdmin()) {
            return [
                'organizer_id' => Auth::id(),
                'organizer_text' => null,
                'organizer_ids' => [],
                'display' => $me['username'] ?? '',
                'matched_user' => null,
            ];
        }
        $matched = $fileInstructor !== null ? $this->matchInstructorAccount($fileInstructor) : null;
        return [
            'organizer_id' => Auth::id(),
            'organizer_text' => $fileInstructor !== null && trim($fileInstructor) !== '' ? trim($fileInstructor) : null,
            'organizer_ids' => $matched !== null ? [(int) $matched['user_id']] : [],
            'display' => $fileInstructor !== null && trim($fileInstructor) !== '' ? trim($fileInstructor) : '—',
            'matched_user' => $matched,
        ];
    }

    // Best-effort match of a name like "MS. ABANILLA" to an account, by
    // last name against the username or the email's local part.
    private function matchInstructorAccount(string $name): ?array
    {
        $clean = strtoupper(trim($name));
        $clean = preg_replace('/^(MS|MR|MRS|DR|PROF)\.?\s+/i', '', $clean) ?? $clean;
        $parts = preg_split('/\s+/', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $last = strtolower(end($parts) ?: '');
        if ($last === '') {
            return null;
        }
        foreach ($this->users->bookable() as $user) {
            if (strtolower((string) $user['username']) === $last) {
                return $user;
            }
            $local = strtolower(explode('@', (string) ($user['email'] ?? ''))[0]);
            if ($local !== '' && $local === $last) {
                return $user;
            }
        }
        return null;
    }
}

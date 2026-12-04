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
use App\Services\NotificationService;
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
        private User $users,
        private NotificationService $notif
    ) {}

    public function index(): void
    {
        Auth::requireLogin();
        $pg = pagination($this->batches->countForUser(Auth::id(), Auth::isAdmin()), 20);
        view('batches/index', [
            'title' => 'Bulk uploads',
            'batches' => $this->batches->allForUser(Auth::id(), Auth::isAdmin(), $pg['perPage'], $pg['offset']),
            'pagination' => $pg,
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
            'rooms' => $this->rooms->all(null, true),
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
        if ($preview === null) {
            flash('error', 'Nothing to create — upload an Excel file first.');
            redirect('batches/upload');
        }
        // Skipped rows the user remapped to a room that exists are created
        // too; the rest stay skipped and are kept on the batch for retry.
        $toCreate = $preview['rows'] ?? [];
        $remainingSkipped = [];
        $remapped = 0;
        $activeRooms = $this->rooms->all(null, true);
        $activeById = [];
        foreach ($activeRooms as $r) {
            $activeById[(int) $r['room_id']] = $r;
        }
        $remap = $_POST['remap'] ?? [];
        foreach ($preview['skipped'] ?? [] as $i => $entry) {
            $roomId = isset($remap[$i]) ? (int) $remap[$i] : 0;
            if (($entry['kind'] ?? '') === 'missing_room' && $roomId > 0 && isset($activeById[$roomId])) {
                $entry['room_id'] = $roomId;
                $entry['room_name'] = $activeById[$roomId]['room_name'];
                $toCreate[] = $entry;
                $remapped++;
            } else {
                $remainingSkipped[] = $entry;
            }
        }
        if (empty($toCreate)) {
            flash('error', 'Nothing to create — pick a room for at least one skipped row, or upload a file whose rooms exist.');
            redirect('batches/preview');
        }
        $organizer = $this->resolveOrganizer($preview['instructor'] ?? null);
        $startDate = $preview['effectivity_date'] ?? date('Y-m-d');
        $filename = (string) $preview['filename'];
        // Admins can confirm the whole group straight away; a forged
        // checkbox from a teacher is ignored.
        $confirmAll = Auth::isAdmin() && (($_POST['confirm_all'] ?? '') === '1');
        $this->db->begin();
        try {
            $batchId = $this->batches->create([
                'uploaded_by' => Auth::id(),
                'source_filename' => $filename,
                'instructor_name' => $organizer['display'],
                'skipped_json' => empty($remainingSkipped) ? null : json_encode($remainingSkipped),
            ]);
            [$created, $conflictCount] = $this->createFromRows($toCreate, $organizer, $startDate, $batchId, $filename, $confirmAll);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            flash('error', 'Could not create the schedules: ' . $e->getMessage());
            redirect('batches/preview');
        }
        unset($_SESSION[self::SESSION_KEY]);
        $msg = 'Created ' . $created . ' schedule(s) from ' . $filename . '.';
        if ($confirmAll && $created > 0) {
            $msg .= ' All ' . $created . ' schedule(s) are confirmed.';
            // The group was created already confirmed: tell its organizer
            // accounts (not the admin who uploaded it).
            $this->notif->notifyMany(
                array_values(array_filter(
                    array_merge([$organizer['organizer_id']], $organizer['organizer_ids'] ?? []),
                    fn ($id) => (int) $id !== Auth::id()
                )),
                'batch_confirmed',
                $created . ' schedule(s) confirmed',
                $created . ' schedule(s) from ' . $filename . ' were confirmed by an admin.',
                'batches/' . $batchId
            );
        } elseif ($created > 0) {
            // New schedules waiting for an admin: one summary per admin,
            // not one notification per schedule.
            $this->notif->notifyAdmins(
                'batch_created',
                $created . ' new schedule(s) awaiting confirmation',
                $created . ' schedule(s) from ' . $filename . ' were uploaded by ' . (Auth::user()['username'] ?? '') . ' and are waiting for an admin to confirm them.',
                'batches/' . $batchId,
                null,
                [Auth::id()]
            );
        }
        if ($remapped > 0) {
            $msg .= ' ' . $remapped . ' skipped row(s) were created in the rooms you picked.';
        }
        if (!empty($remainingSkipped)) {
            $rooms = array_values(array_unique(array_map(fn ($s) => (string) ($s['room_name'] ?? ''), array_filter($remainingSkipped, fn ($s) => ($s['kind'] ?? '') === 'missing_room'))));
            $msg .= ' ' . count($remainingSkipped) . ' row(s) still skipped'
                . ($rooms ? ' (rooms: ' . implode(', ', $rooms) . ')' : '')
                . ($this->batches->hasSkippedColumn()
                    ? ' — create the rooms, then retry them from the group page.'
                    : ' — create the rooms and upload the file again to add them.');
        }
        if ($conflictCount > 0) {
            $msg .= ' ' . $conflictCount . ' occurrence(s) overlap existing bookings — an admin can confirm which one goes ahead.';
        }
        flash('success', $msg);
        redirect('batches/' . $batchId);
    }

    // Retry the rows a batch skipped once their rooms exist. Re-checks each
    // skipped row against the rooms in the system now and creates the ones
    // that resolve; the rest stay on the batch for another retry.
    public function retrySkipped(int $id): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('batches/' . $id);
        }
        $batch = $this->batches->find($id);
        if ($batch === null) {
            flash('error', 'Upload group not found.');
            redirect('batches');
        }
        if (!$this->batches->canManage($batch, Auth::id(), Auth::isAdmin())) {
            flash('error', 'Only the uploader or an admin can retry skipped rows.');
            redirect('batches/' . $id);
        }
        $skipped = $batch['skipped'] ?? [];
        $missing = array_values(array_filter($skipped, fn ($e) => ($e['kind'] ?? '') === 'missing_room'));
        if (empty($missing)) {
            flash('error', 'Nothing to retry — no skipped rows are waiting on a room.');
            redirect('batches/' . $id);
        }
        $rooms = $this->rooms->all(null, true);
        $toCreate = [];
        $remaining = [];
        foreach ($missing as $entry) {
            $room = BulkScheduleParser::matchRoomName((string) $entry['room_name'], $rooms);
            if ($room !== null && !empty($entry['days']) && !empty($entry['start_time']) && !empty($entry['end_time'])) {
                $entry['room_id'] = (int) $room['room_id'];
                $entry['room_name'] = $room['room_name'];
                $toCreate[] = $entry;
            } else {
                $remaining[] = $entry;
            }
        }
        foreach ($skipped as $entry) {
            if (($entry['kind'] ?? '') !== 'missing_room') {
                $remaining[] = $entry;
            }
        }
        if (empty($toCreate)) {
            $names = array_values(array_unique(array_map(fn ($s) => (string) $s['room_name'], $missing)));
            flash('error', 'Those rooms still do not exist (' . implode(', ', $names) . ') — create them first, then retry.');
            redirect('batches/' . $id);
        }
        // Same organizer and start date as the schedules already in the
        // group, so the retried ones match.
        $existing = $this->schedules->all(['batch_id' => $id]);
        if (!empty($existing)) {
            $startDate = min(array_column($existing, 'start_date'));
            $first = $existing[0];
            $organizer = [
                'organizer_id' => (int) $first['organizer_id'],
                'organizer_text' => $first['organizer_text'] ?? null,
                'organizer_ids' => $this->schedules->organizerUserIds((int) $first['schedule_id']),
            ];
        } else {
            $startDate = date('Y-m-d');
            $organizer = [
                'organizer_id' => Auth::id(),
                'organizer_text' => $batch['instructor_name'] ?? null,
                'organizer_ids' => [],
            ];
        }
        $this->db->begin();
        try {
            [$created, $conflictCount] = $this->createFromRows($toCreate, $organizer, $startDate, $id, (string) $batch['source_filename']);
            $this->batches->updateSkipped($id, $remaining);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            flash('error', 'Could not retry the skipped rows: ' . $e->getMessage());
            redirect('batches/' . $id);
        }
        $msg = 'Created ' . $created . ' schedule(s) from the skipped rows.';
        if ($created > 0) {
            // One summary for the admins (these still need confirming) and
            // one for the batch's organizer, instead of one per schedule.
            $this->notif->notifyAdmins(
                'batch_schedules_added',
                $created . ' schedule(s) added to a group',
                $created . ' schedule(s) from the skipped rows were added to the group "' . $batch['source_filename'] . '" and are awaiting confirmation.',
                'batches/' . $id,
                null,
                [Auth::id()]
            );
            $this->notif->notifyMany(
                array_values(array_filter(
                    array_merge([$organizer['organizer_id']], $organizer['organizer_ids'] ?? []),
                    fn ($uid) => (int) $uid !== Auth::id()
                )),
                'batch_schedules_added',
                $created . ' schedule(s) added to your group',
                $created . ' schedule(s) from the skipped rows were added to the group "' . $batch['source_filename'] . '".',
                'batches/' . $id
            );
        }
        if (!empty($remaining)) {
            $names = array_values(array_unique(array_map(fn ($s) => (string) ($s['room_name'] ?? ''), array_filter($remaining, fn ($s) => ($s['kind'] ?? '') === 'missing_room'))));
            $msg .= ' ' . count($remaining) . ' row(s) still skipped'
                . ($names ? ' (rooms: ' . implode(', ', $names) . ')' : '')
                . '.';
        }
        if ($conflictCount > 0) {
            $msg .= ' ' . $conflictCount . ' occurrence(s) overlap existing bookings — an admin can confirm which one goes ahead.';
        }
        flash('success', $msg);
        redirect('batches/' . $id);
    }

    // Create schedules from parsed rows (preview rows, remapped skipped
    // rows, or retried skipped rows) inside the caller's transaction.
    // Returns [created count, overlapping occurrence count].
    private function createFromRows(array $rows, array $organizer, string $startDate, int $batchId, string $filename, bool $confirmAll = false): array
    {
        $created = 0;
        $conflictCount = 0;
        foreach ($rows as $row) {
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
                'admin_confirmed' => $confirmAll ? 1 : 0,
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
        return [$created, $conflictCount];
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
            'unconfirmed' => $this->schedules->countUnconfirmedInBatch($id),
        ]);
    }

    // Edit a whole upload group at once (admin only): the instructor name
    // text and the instructor accounts, with the same search + tag picker
    // the single schedule form uses. The change applies to every schedule
    // in the group — the batch's instructor_name, each schedule's
    // organizer_text, and each schedule's listed organizer accounts.
    // The creator of each schedule (organizer_id) is left alone, exactly
    // like the single form.
    public function edit(int $id): void
    {
        Auth::requireAdmin();
        $batch = $this->batches->find($id);
        if ($batch === null) {
            flash('error', 'Upload group not found.');
            redirect('batches');
        }
        $schedules = $this->schedules->all(['batch_id' => $id]);
        $organizerIds = [];
        foreach ($schedules as $s) {
            foreach ($this->schedules->organizerUserIds((int) $s['schedule_id']) as $uid) {
                $organizerIds[$uid] = true;
            }
        }
        view('batches/edit', [
            'title' => 'Edit group: ' . $batch['source_filename'],
            'batch' => $batch,
            'schedule_count' => count($schedules),
            'organizerUsers' => $this->users->bookable(),
            'organizerIds' => array_keys($organizerIds),
            'showOrganizerFields' => $this->schedules->hasOrganizersTable() && $this->schedules->hasOrganizerTextColumn(),
        ]);
    }

    public function update(int $id): void
    {
        Auth::requireAdmin();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('batches/' . $id);
        }
        $batch = $this->batches->find($id);
        if ($batch === null) {
            flash('error', 'Upload group not found.');
            redirect('batches');
        }
        $text = trim((string) ($_POST['instructor_name'] ?? ''));
        $text = $text !== '' ? mb_substr($text, 0, 255) : null;
        $organizerIds = $this->filterOrganizerIds($_POST['organizer_ids'] ?? []);
        $schedules = $this->schedules->all(['batch_id' => $id]);
        $oldIds = [];
        foreach ($schedules as $s) {
            foreach ($this->schedules->organizerUserIds((int) $s['schedule_id']) as $uid) {
                $oldIds[$uid] = true;
            }
        }
        $this->db->begin();
        try {
            $this->batches->update($id, ['instructor_name' => $text]);
            foreach ($schedules as $s) {
                $this->schedules->setOrganizer((int) $s['schedule_id'], $text, $organizerIds);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            flash('error', 'Could not update the group: ' . $e->getMessage());
            redirect('batches/' . $id);
        }
        // Tell only the accounts that were newly added as organizers —
        // re-saving the same accounts does not spam them again.
        $added = array_values(array_diff($organizerIds, array_keys($oldIds)));
        if ($added) {
            $this->notif->notifyMany(
                $added,
                'batch_organizer_changed',
                'You are now an organizer of ' . count($schedules) . ' schedule(s) in a group',
                'The group "' . $batch['source_filename'] . '" now lists you as an organizer'
                    . ($text ? ' for instructor ' . $text : '') . '.',
                'batches/' . $id
            );
        }
        flash('success', 'Group updated — the instructor name and organizer accounts now apply to all ' . count($schedules) . ' schedule(s) in this group.');
        redirect('batches/' . $id);
    }

    // Keep only ids of accounts that can actually be organizers (same
    // rule as the single schedule form): a forged id for a plain student
    // or a made-up user is dropped.
    private function filterOrganizerIds(mixed $ids): array
    {
        if (!is_array($ids)) {
            return [];
        }
        $allowed = array_map(fn ($u) => (int) $u['user_id'], $this->users->bookable());
        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn ($v) => $v > 0 && in_array($v, $allowed, true)
        )));
    }

    // Confirm every unconfirmed schedule in the group at once (admin
    // only) — instead of opening each schedule and confirming it one by
    // one.
    public function confirmAll(int $id): void
    {
        Auth::requireAdmin();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('batches/' . $id);
        }
        $batch = $this->batches->find($id);
        if ($batch === null) {
            flash('error', 'Upload group not found.');
            redirect('batches');
        }
        // How many unconfirmed schedules each organizer has in the group,
        // so each person is told about their own schedules only.
        $perOrganizer = [];
        foreach ($this->schedules->all(['batch_id' => $id]) as $s) {
            if (!empty($s['admin_confirmed'])) {
                continue;
            }
            foreach ($this->notif->organizerIds($s) as $uid) {
                $perOrganizer[$uid] = ($perOrganizer[$uid] ?? 0) + 1;
            }
        }
        $n = $this->schedules->confirmBatch($id);
        foreach ($perOrganizer as $uid => $count) {
            if ($uid === Auth::id()) {
                continue;
            }
            $this->notif->notify(
                $uid, 'batch_confirmed',
                $count . ' schedule(s) confirmed',
                $count . ' schedule(s) in the group "' . $batch['source_filename'] . '" were confirmed by an admin.',
                'batches/' . $id
            );
        }
        flash('success', $n > 0
            ? 'Confirmed ' . $n . ' schedule(s) in this group.'
            : 'Every schedule in this group is already confirmed.');
        redirect('batches/' . $id);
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

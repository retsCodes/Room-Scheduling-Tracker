<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\ScheduleBatch;
use App\Models\ScheduleException;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\NotificationService;
use App\Services\RecurrenceService;

final class ScheduleController
{
    public function __construct(
        private Database $db,
        private Schedule $schedules,
        private ScheduleOccurrence $occurrences,
        private ScheduleException $exceptions,
        private Room $rooms,
        private RecurrenceService $recurrence,
        private AvailabilityService $availability,
        private User $users,
        private ScheduleBatch $batches,
        private NotificationService $notif
    ) {}

    // Who can manage a schedule: admins, its creator, and any account
    // listed as an organizer of it.
    private function canManage(array $schedule): bool
    {
        if (Auth::isAdmin()) {
            return true;
        }
        if ((int) $schedule['organizer_id'] === Auth::id()) {
            return true;
        }
        return in_array(Auth::id(), $this->schedules->organizerUserIds((int) $schedule['schedule_id']), true);
    }

    // Keep only organizer ids that belong to accounts allowed to book.
    private function filterOrganizerIds(array $ids): array
    {
        $allowed = array_column($this->users->bookable(), 'user_id');
        return array_values(array_unique(array_intersect(array_map('intval', $ids), $allowed)));
    }

    public function index(): void
    {
        Auth::requireLogin();
        $filters = [
            'room_id' => isset($_GET['room_id']) && $_GET['room_id'] !== '' ? (int) $_GET['room_id'] : null,
            'status'  => $_GET['status'] ?? 'active',
            'search'  => trim((string) ($_GET['search'] ?? '')),
            'section' => trim((string) ($_GET['section'] ?? '')),
        ];
        $filters = array_filter($filters, fn ($v) => $v !== '' && $v !== null);
        $pg = pagination($this->schedules->countAll($filters), 20);
        view('schedules/index', [
            'title' => 'Schedules',
            'schedules' => $this->schedules->all($filters, $pg['perPage'], $pg['offset']),
            'rooms' => $this->rooms->all(),
            'sections' => $this->schedules->distinctSections(),
            'filters' => $filters,
            'pagination' => $pg,
        ]);
    }

    
    public function calendar(): void
    {
        Auth::requireLogin();
        $month = $_GET['month'] ?? date('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }
        $first = $month . '-01';
        $last = date('Y-m-t', strtotime($first));
        $roomId = isset($_GET['room_id']) && $_GET['room_id'] !== '' ? (int) $_GET['room_id'] : null;
        $occurrences = $this->occurrences->forDateRange($first, $last, $roomId);
        $byDate = [];
        foreach ($occurrences as $occ) {
            $byDate[$occ['occurrence_date']][] = $occ;
        }
        view('schedules/calendar', [
            'title' => 'Calendar - ' . date('F Y', strtotime($first)),
            'month' => $month, 'first' => $first, 'by_date' => $byDate,
            'rooms' => $this->rooms->all(), 'room_id' => $roomId,
        ]);
    }

    public function show(int $id): void
    {
        Auth::requireLogin();
        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            flash('error', 'Schedule not found.');
            redirect('schedules');
        }
        view('schedules/show', [
            'title' => $schedule['schedule_title'],
            'schedule' => $schedule,
            'occurrences' => $this->occurrences->forSchedule($id),
            'exceptions' => $this->exceptions->forSchedule($id),
            'rooms' => $this->rooms->all(),
            'canManage' => $this->canManage($schedule),
        ]);
    }

    public function create(): void
    {
        Auth::requireCanBook();
        $prefill = [
            'room_id' => isset($_GET['room_id']) ? (int) $_GET['room_id'] : 0,
            'start_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date'] ?? '')) ? $_GET['date'] : date('Y-m-d'),
            'start_time' => preg_match('/^\d{2}:\d{2}$/', (string) ($_GET['start_time'] ?? '')) ? $_GET['start_time'] : '09:00',
            'end_time' => preg_match('/^\d{2}:\d{2}$/', (string) ($_GET['end_time'] ?? '')) ? $_GET['end_time'] : '10:00',
        ];
        // ?batch_id= — creating one schedule inside an upload group.
        $batch = null;
        if (!empty($_GET['batch_id'])) {
            $candidate = $this->batches->find((int) $_GET['batch_id']);
            if ($candidate !== null && $this->batches->canManage($candidate, Auth::id(), Auth::isAdmin())) {
                $batch = $candidate;
            }
        }
        view('schedules/form', [
            'title' => 'New schedule', 'schedule' => null, 'rooms' => $this->rooms->all(null, true),
            'prefill' => $prefill, 'batch' => $batch,
            'organizerUsers' => $this->users->bookable(),
            'organizerIds' => [],
            'showOrganizerFields' => $this->schedules->hasOrganizersTable() && $this->schedules->hasOrganizerTextColumn(),
        ]);
    }

    public function store(): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('schedules');
        }
        $data = $this->formData();
        $error = $this->validate($data);
        if ($error) {
            flash('error', $error);
            redirect('schedules/create');
        }
        if (Auth::isAdmin()) {
            $data['organizer_ids'] = $this->filterOrganizerIds($data['organizer_ids'] ?? []);
        } else {
            $data['organizer_text'] = null;
            $data['organizer_ids'] = [];
        }
        // Adding one schedule to an upload group (from the batch page):
        // only the group's uploader or an admin may do it.
        if (!empty($_POST['batch_id'])) {
            $batch = $this->batches->find((int) $_POST['batch_id']);
            if ($batch !== null && $this->batches->canManage($batch, Auth::id(), Auth::isAdmin())) {
                $data['batch_id'] = (int) $batch['batch_id'];
            }
        }
        $dates = $this->recurrence->datesFor(
            $data + ['schedule_id' => 0],
            new \DateTimeImmutable($data['start_date']),
            new \DateTimeImmutable($data['end_date'] ?? $data['start_date'])
        );
        $conflicts = $this->availability->checkSeries($data, $dates);
        $this->db->begin();
        try {
            $id = $this->schedules->create($data);
            $saved = $this->schedules->find($id);
            $this->recurrence->generate($saved);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            flash('error', 'Could not save the schedule: ' . $e->getMessage());
            redirect('schedules/create');
        }
        $msg = 'Schedule created with ' . count($dates) . ' occurrence(s).';
        if ($conflicts) {
            $msg .= ' It overlaps ' . count($conflicts) . ' existing booking(s) - an admin can confirm which one goes ahead.';
        }
        $this->notif->notifyScheduleChange(
            $saved, Auth::id(), Auth::isAdmin(), 'schedule_created',
            'New schedule: "' . $saved['schedule_title'] . '"',
            $this->scheduleLine($saved) . ' · by ' . (Auth::user()['username'] ?? '') . ' · awaiting confirmation',
            'schedules/' . $id
        );
        flash('success', $msg);
        redirect('schedules/' . $id);
    }

    public function edit(int $id): void
    {
        Auth::requireCanBook();
        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            flash('error', 'Schedule not found.');
            redirect('schedules');
        }
        if (!$this->canManage($schedule)) {
            flash('error', 'You can only edit your own schedules.');
            redirect('schedules/' . $id);
        }
        view('schedules/form', [
            'title' => 'Edit schedule', 'schedule' => $schedule, 'rooms' => $this->rooms->all(null, true),
            'organizerUsers' => $this->users->bookable(),
            'organizerIds' => $this->schedules->organizerUserIds($id),
            'showOrganizerFields' => $this->schedules->hasOrganizersTable() && $this->schedules->hasOrganizerTextColumn(),
        ]);
    }

    public function update(int $id): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('schedules');
        }
        $existing = $this->schedules->find($id);
        if ($existing === null) {
            flash('error', 'Schedule not found.');
            redirect('schedules');
        }
        if (!$this->canManage($existing)) {
            flash('error', 'You can only edit your own schedules.');
            redirect('schedules/' . $id);
        }
        $data = $this->formData();
        $data['organizer_id'] = (int) $existing['organizer_id'];
        if (Auth::isAdmin()) {
            $data['organizer_ids'] = $this->filterOrganizerIds($data['organizer_ids'] ?? []);
        } else {
            unset($data['organizer_text'], $data['organizer_ids']);
        }
        $error = $this->validate($data);
        if ($error) {
            flash('error', $error);
            redirect('schedules/' . $id . '/edit');
        }
        $dates = $this->recurrence->datesFor(
            $data + ['schedule_id' => $id],
            new \DateTimeImmutable($data['start_date']),
            new \DateTimeImmutable($data['end_date'] ?? $data['start_date'])
        );
        $conflicts = $this->availability->checkSeries($data, $dates, $id);
        $this->db->begin();
        try {
            $this->schedules->update($id, $data);
            $saved = $this->schedules->find($id);
            $this->recurrence->generate($saved);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            flash('error', 'Could not update the schedule: ' . $e->getMessage());
            redirect('schedules/' . $id . '/edit');
        }
        $msg = 'Schedule updated and occurrences regenerated.';
        if ($conflicts) {
            $msg .= ' It now overlaps ' . count($conflicts) . ' existing booking(s) - an admin can confirm which one goes ahead.';
        }
        $changes = $this->changeSummary($existing, $data);
        $this->notif->notifyScheduleChange(
            $saved, Auth::id(), Auth::isAdmin(), 'schedule_edited',
            'Schedule edited: "' . $saved['schedule_title'] . '"',
            !empty($changes) ? 'Changed: ' . implode('; ', $changes) : 'The schedule details were updated.',
            'schedules/' . $id
        );
        flash('success', $msg);
        redirect('schedules/' . $id);
    }

    
    // Confirm every schedule that is still waiting (admin only) — the
    // admin dashboard's "Confirm all" button for the awaiting list.
    public function confirmAll(): void
    {
        Auth::requireAdmin();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('admin');
        }
        $n = $this->schedules->confirmAllUnconfirmed();
        flash('success', $n > 0
            ? 'Confirmed ' . $n . ' schedule(s).'
            : 'Nothing was waiting — every active schedule is already confirmed.');
        redirect('admin');
    }

    public function confirm(int $id): void
    {
        Auth::requireAdmin();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('schedules/' . $id);
        }
        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            flash('error', 'Schedule not found.');
            redirect('schedules');
        }
        $confirmed = ($_POST['confirmed'] ?? '') === '1';
        $this->schedules->setConfirmed($id, $confirmed);
        $this->notif->notifyScheduleChange(
            $schedule, Auth::id(), true, $confirmed ? 'schedule_confirmed' : 'schedule_unconfirmed',
            ($confirmed ? 'Schedule confirmed: "' : 'Confirmation removed: "') . $schedule['schedule_title'] . '"',
            $this->scheduleLine($schedule) . ($confirmed ? '' : ' · it is no longer confirmed'),
            'schedules/' . $id
        );
        flash('success', $confirmed ? 'Schedule confirmed by admin.' : 'Admin confirmation removed.');
        redirect('schedules/' . $id);
    }

    public function destroy(int $id): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('schedules');
        }
        $schedule = $this->schedules->find($id);
        $this->schedules->delete($id);
        if ($schedule !== null) {
            $this->notif->notifyScheduleChange(
                $schedule, Auth::id(), Auth::isAdmin(), 'schedule_deleted',
                'Schedule deleted: "' . $schedule['schedule_title'] . '"',
                $this->scheduleLine($schedule) . ' · by ' . (Auth::user()['username'] ?? ''),
                'schedules', false
            );
        }
        flash('success', 'Schedule deleted.');
        redirect('schedules');
    }

    public function cancel(int $id): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('schedules');
        }
        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            flash('error', 'Schedule not found.');
            redirect('schedules');
        }
        $this->schedules->setStatus($id, 'cancelled');
        $this->occurrences->deleteFutureForSchedule($id, date('Y-m-d'));
        $this->notif->notifyScheduleChange(
            $schedule, Auth::id(), Auth::isAdmin(), 'schedule_cancelled',
            'Schedule cancelled: "' . $schedule['schedule_title'] . '"',
            $this->scheduleLine($schedule) . ' · by ' . (Auth::user()['username'] ?? ''),
            'schedules/' . $id
        );
        flash('success', 'Schedule cancelled.');
        redirect('schedules/' . $id);
    }

    
    public function storeException(int $id): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('schedules/' . $id);
        }
        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            flash('error', 'Schedule not found.');
            redirect('schedules');
        }
        $asArray = fn($v) => is_array($v) ? $v : [$v];
        $originals = $asArray($_POST['original_date'] ?? []);
        $types = $asArray($_POST['exception_type'] ?? []);
        $newDates = $asArray($_POST['new_date'] ?? []);
        $newRooms = $asArray($_POST['new_room_id'] ?? []);
        $newStarts = $asArray($_POST['new_start_time'] ?? []);
        $newEnds = $asArray($_POST['new_end_time'] ?? []);
        $reasons = $asArray($_POST['exception_reason'] ?? []);
        $rows = [];
        foreach ($originals as $i => $original) {
            $original = (string) $original;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $original)) continue;
            $type = in_array($types[$i] ?? '', ScheduleException::TYPES, true) ? $types[$i] : 'skipped';
            $newDate = trim((string) ($newDates[$i] ?? '')) ?: null;
            if ($type === 'moved' && !$newDate) {
                flash('error', 'A moved exception needs a new date.');
                redirect('schedules/' . $id);
            }
            $rows[] = [
                'schedule_id' => $id,
                'original_date' => $original,
                'exception_type' => $type,
                'new_date' => $newDate,
                'new_room_id' => !empty($newRooms[$i]) ? (int) $newRooms[$i] : null,
                'new_start_time' => trim((string) ($newStarts[$i] ?? '')) ?: null,
                'new_end_time' => trim((string) ($newEnds[$i] ?? '')) ?: null,
                'exception_reason' => trim((string) ($reasons[$i] ?? '')) ?: null,
                'created_by' => Auth::id(),
            ];
        }
        if (empty($rows)) {
            flash('error', 'Add at least one exception with a valid original date.');
            redirect('schedules/' . $id);
        }
        $this->db->begin();
        try {
            foreach ($rows as $row) $this->exceptions->create($row);
            $saved = $this->schedules->find($id);
            $this->recurrence->generate($saved);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            flash('error', 'Could not save the exceptions: ' . $e->getMessage());
            redirect('schedules/' . $id);
        }
        flash('success', count($rows) === 1 ? 'Exception saved and occurrences updated.' : count($rows) . ' exceptions saved and occurrences updated.');
        $lines = [];
        foreach (array_slice($rows, 0, 3) as $row) {
            $d = date('M j, Y', strtotime($row['original_date']));
            if ($row['exception_type'] === 'moved') {
                $line = 'Moved: ' . $d;
                if (!empty($row['new_date'])) {
                    $line .= ' → ' . date('M j, Y', strtotime($row['new_date']));
                }
                if (!empty($row['new_room_id'])) {
                    $nr = $this->rooms->find((int) $row['new_room_id']);
                    $line .= ' · ' . ($nr['room_name'] ?? '');
                }
                if (!empty($row['new_start_time']) && !empty($row['new_end_time'])) {
                    $line .= ' · ' . time_12h($row['new_start_time']) . '–' . time_12h($row['new_end_time']);
                }
            } elseif ($row['exception_type'] === 'skipped') {
                $line = 'Skipped: ' . $d;
            } else {
                $line = 'Changed: ' . $d;
                if (!empty($row['new_room_id'])) {
                    $nr = $this->rooms->find((int) $row['new_room_id']);
                    $line .= ' · ' . ($nr['room_name'] ?? '');
                }
                if (!empty($row['new_start_time']) && !empty($row['new_end_time'])) {
                    $line .= ' · ' . time_12h($row['new_start_time']) . '–' . time_12h($row['new_end_time']);
                }
            }
            if (!empty($row['exception_reason'])) {
                $line .= ' (' . $row['exception_reason'] . ')';
            }
            $lines[] = $line;
        }
        if (count($rows) > 3) {
            $lines[] = 'and ' . (count($rows) - 3) . ' more change(s).';
        }
        $type = 'schedule_changed';
        foreach ($rows as $row) {
            if ($row['exception_type'] === 'moved') {
                $type = 'schedule_moved';
                break;
            }
        }
        if ($type === 'schedule_changed') {
            foreach ($rows as $row) {
                if ($row['exception_type'] === 'skipped') {
                    $type = 'schedule_skipped';
                    break;
                }
            }
        }
        $this->notif->notifyScheduleChange(
            $schedule, Auth::id(), Auth::isAdmin(), $type,
            'Schedule changed: "' . $schedule['schedule_title'] . '"',
            implode("\n", $lines),
            'schedules/' . $id
        );
        redirect('schedules/' . $id);
    }

    public function deleteException(int $id, int $exceptionId): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('schedules/' . $id);
        }
        $schedule = $this->schedules->find($id);
        $ex = $this->exceptions->find($exceptionId);
        if ($schedule === null || $ex === null || (int) $ex['schedule_id'] !== $id) {
            flash('error', 'Exception not found.');
            redirect('schedules/' . $id);
        }
        $this->db->begin();
        try {
            $this->exceptions->delete($exceptionId);
            $saved = $this->schedules->find($id);
            $this->recurrence->generate($saved);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            flash('error', 'Could not remove the exception: ' . $e->getMessage());
            redirect('schedules/' . $id);
        }
        flash('success', 'Exception removed and occurrences updated.');
        $this->notif->notifyScheduleChange(
            $schedule, Auth::id(), Auth::isAdmin(), 'exception_removed',
            'Schedule change removed: "' . $schedule['schedule_title'] . '"',
            'The ' . $ex['exception_type'] . ' change for ' . date('M j, Y', strtotime($ex['original_date'])) . ' was removed — the original booking is back.',
            'schedules/' . $id
        );
        redirect('schedules/' . $id);
    }

    // One line describing a schedule, for notification bodies.
    private function scheduleLine(array $schedule): string
    {
        $days = implode(', ', array_map(fn ($d) => day_name((int) $d), $schedule['days'] ?? []));
        $line = (string) ($schedule['room_name'] ?? '');
        if ($days !== '') {
            $line .= ' · ' . $days;
        }
        $line .= ' · ' . time_12h((string) $schedule['start_time']) . '–' . time_12h((string) $schedule['end_time']);
        return $line;
    }

    // What changed between the old schedule and the new form data, as a
    // human-readable list, for the edit notification.
    private function changeSummary(array $old, array $new): array
    {
        $changes = [];
        if ((string) ($old['schedule_title'] ?? '') !== (string) ($new['schedule_title'] ?? '')) {
            $changes[] = 'Title: "' . $old['schedule_title'] . '" → "' . $new['schedule_title'] . '"';
        }
        if ((int) ($old['room_id'] ?? 0) !== (int) ($new['room_id'] ?? 0)) {
            $newRoom = $this->rooms->find((int) ($new['room_id'] ?? 0));
            $changes[] = 'Room: ' . ($old['room_name'] ?? '') . ' → ' . ($newRoom['room_name'] ?? '');
        }
        if (($old['start_date'] ?? '') !== ($new['start_date'] ?? '')) {
            $changes[] = 'Starts: ' . ($old['start_date'] ?? '') . ' → ' . ($new['start_date'] ?? '');
        }
        if (($old['end_date'] ?? '') !== ($new['end_date'] ?? '')) {
            $changes[] = 'Ends: ' . ($old['end_date'] ?? 'open-ended') . ' → ' . ($new['end_date'] ?? 'open-ended');
        }
        $oldTime = time_12h((string) $old['start_time']) . '–' . time_12h((string) $old['end_time']);
        $newTime = time_12h((string) $new['start_time']) . '–' . time_12h((string) $new['end_time']);
        if ($oldTime !== $newTime) {
            $changes[] = 'Time: ' . $oldTime . ' → ' . $newTime;
        }
        $oldDays = array_map('intval', (array) ($old['days'] ?? []));
        $newDays = array_map('intval', (array) ($new['days'] ?? []));
        sort($oldDays);
        sort($newDays);
        if ($oldDays !== $newDays) {
            $fmt = fn ($days) => implode(', ', array_map(fn ($d) => day_name((int) $d), $days));
            $changes[] = 'Days: ' . $fmt($oldDays) . ' → ' . $fmt($newDays);
        }
        if (($old['section'] ?? null) !== ($new['section'] ?? null)) {
            $changes[] = 'Section: ' . ($old['section'] ?? '—') . ' → ' . ($new['section'] ?? '—');
        }
        if (($old['schedule_status'] ?? '') !== ($new['schedule_status'] ?? '')) {
            $changes[] = 'Status: ' . ($old['schedule_status'] ?? '') . ' → ' . ($new['schedule_status'] ?? '');
        }
        if (($old['recurrence_type'] ?? '') !== ($new['recurrence_type'] ?? '')) {
            $changes[] = 'Repeats: ' . recurrence_label((string) $old['recurrence_type']) . ' → ' . recurrence_label((string) $new['recurrence_type']);
        }
        return $changes;
    }

    private function formData(): array
    {
        $endDate = trim((string) ($_POST['end_date'] ?? ''));
        return [
            'organizer_id' => Auth::id(),
            'room_id' => (int) ($_POST['room_id'] ?? 0),
            'schedule_title' => trim((string) ($_POST['schedule_title'] ?? '')),
            'schedule_description' => trim((string) ($_POST['schedule_description'] ?? '')) ?: null,
            'section' => trim((string) ($_POST['section'] ?? '')) ?: null,
            'recurrence_type' => in_array($_POST['recurrence_type'] ?? '', Schedule::RECURRENCE_TYPES, true)
                ? $_POST['recurrence_type'] : 'one_time',
            'start_date' => (string) ($_POST['start_date'] ?? ''),
            'end_date' => $endDate !== '' ? $endDate : null,
            'start_time' => (string) ($_POST['start_time'] ?? ''),
            'end_time' => (string) ($_POST['end_time'] ?? ''),
            'schedule_status' => in_array($_POST['schedule_status'] ?? '', Schedule::STATUSES, true)
                ? $_POST['schedule_status'] : 'active',
            'organizer_text' => trim((string) ($_POST['organizer_text'] ?? '')) ?: null,
            'organizer_ids' => array_map('intval', (array) ($_POST['organizer_ids'] ?? [])),
            'days' => array_map('intval', (array) ($_POST['days'] ?? [])),
        ];
    }

    private function validate(array $data): ?string
    {
        if ($data['room_id'] <= 0 || $this->rooms->find($data['room_id']) === null) {
            return 'Choose a valid room.';
        }
        if ($data['schedule_title'] === '') {
            return 'A title is required.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['start_date'])) {
            return 'Start date is required (YYYY-MM-DD).';
        }
        if ($data['end_date'] && $data['end_date'] < $data['start_date']) {
            return 'End date cannot be before the start date.';
        }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $data['start_time'])
            || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $data['end_time'])) {
            return 'Start and end times are required (24-hour).';
        }
        if ($data['end_time'] <= $data['start_time']) {
            return 'End time must be later than start time.';
        }
        if ($data['recurrence_type'] === 'weekly' && empty($data['days'])) {
            return 'Weekly schedules need at least one weekday selected.';
        }
        if ($data['recurrence_type'] !== 'one_time' && empty($data['end_date'])) {
            return 'Recurring schedules need an end date (or pick one_time).';
        }
        return null;
    }
}

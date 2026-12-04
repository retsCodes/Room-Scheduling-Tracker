<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Services\NotificationService;

final class OccurrenceController
{
    public function __construct(
        private ScheduleOccurrence $occurrences,
        private Schedule $schedules,
        private NotificationService $notif
    ) {}

    public function index(): void
    {
        Auth::requireLogin();
        $from = trim((string) ($_GET['from'] ?? ''));
        $to = trim((string) ($_GET['to'] ?? ''));
        $roomId = isset($_GET['room_id']) && $_GET['room_id'] !== '' ? (int) $_GET['room_id'] : null;
        if ($from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = '';
        if ($to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = '';
        $pg = pagination($this->occurrences->countForDateRange($from, $to, $roomId), 20);
        view('occurrences/index', [
            'title' => 'Schedule History',
            'occurrences' => $this->occurrences->forDateRange($from, $to, $roomId, $pg['perPage'], $pg['offset']),
            'from' => $from, 'to' => $to, 'room_id' => $roomId,
            'pagination' => $pg,
        ]);
    }

    public function setStatus(int $id): void
    {
        Auth::requireCanBook();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('occurrences');
        }
        $status = in_array($_POST['status'] ?? '', ScheduleOccurrence::STATUSES, true)
            ? $_POST['status'] : 'scheduled';
        $occ = $this->occurrences->find($id);
        if ($occ === null) {
            flash('error', 'Occurrence not found.');
            redirect('occurrences');
        }
        $this->occurrences->setStatus($id, $status);
        $schedule = $this->schedules->find((int) $occ['schedule_id']);
        if ($schedule !== null) {
            $when = date('M j, Y', strtotime($occ['occurrence_date']));
            $this->notif->notifyScheduleChange(
                $schedule, Auth::id(), Auth::isAdmin(),
                $status === 'cancelled' ? 'occurrence_cancelled' : 'occurrence_restored',
                ($status === 'cancelled' ? 'Occurrence cancelled: "' : 'Occurrence restored: "') . $schedule['schedule_title'] . '"',
                'The ' . $when . ' occurrence (' . $occ['room_name'] . ' · ' . time_12h((string) $occ['start_time']) . '–' . time_12h((string) $occ['end_time']) . ') was ' . ($status === 'cancelled' ? 'cancelled' : 'put back on the schedule') . ' by ' . (Auth::user()['username'] ?? '') . '.',
                'schedules/' . (int) $occ['schedule_id']
            );
        }
        flash('success', 'Occurrence marked as ' . $status . '.');
        redirect('schedules/' . (int) $occ['schedule_id']);
    }
}

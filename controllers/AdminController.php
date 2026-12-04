<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Models\Map;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\ScheduleBatch;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Services\AvailabilityService;


final class AdminController
{
    public function __construct(
        private User $users,
        private Room $rooms,
        private Map $maps,
        private Schedule $schedules,
        private ScheduleOccurrence $occurrences,
        private AvailabilityService $availability,
        private ScheduleBatch $batches
    ) {}

    public function index(): void
    {
        Auth::requireAdmin();
        $today = date('Y-m-d');
        $now = date('H:i:s');
        $weekEnd = date('Y-m-d', strtotime($today . ' +6 days'));
        $status = $this->availability->roomStatusAt($today, $now);
        $freeNow = count(array_filter($status, fn ($s) => $s['free']));
        $unconfirmedTotal = $this->schedules->countAll(['unconfirmed' => true]);
        $pg = pagination($unconfirmedTotal, 10, 'awaiting_page');
        $allUsers = $this->users->all();
        view('admin/index', [
            'title' => 'Admin dashboard',
            'layout' => 'admin',
            'stats' => [
                'users' => count($allUsers),
                'rooms' => count($this->rooms->all()),
                'maps' => count($this->maps->all()),
                'unconfirmed' => $unconfirmedTotal,
                'today' => count($this->occurrences->forDateRange($today, $today)),
                'week' => count($this->occurrences->forDateRange($today, $weekEnd)),
                'free_now' => $freeNow,
                'busy_now' => count($status) - $freeNow,
                'awaiting_batches' => $this->batches->countAwaiting(),
            ],
            'unconfirmed' => $this->schedules->all(['unconfirmed' => true], $pg['perPage'], $pg['offset']),
            'awaiting_pagination' => $pg,
            'today_occurrences' => $this->occurrences->forDateRange($today, $today),
            'batches' => $this->batches->allForUser(Auth::id(), true, 5),
            'recent' => $this->schedules->recentlyCreated(5),
        ]);
    }
}

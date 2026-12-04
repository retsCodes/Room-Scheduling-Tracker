<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

// In-app notifications (round 39): instructors learn the status of the
// rooms they scheduled (confirmed, cancelled, moved, edited...), admins
// learn about new schedules waiting for confirmation and about schedules
// other people changed. Links are stored as app-relative paths
// ('schedules/5', 'batches/3') and rendered with url().
//
// The service degrades gracefully until migration 009 runs: notify()
// calls become no-ops and reads return empty, so no schedule action can
// crash on a database that has no notifications table yet.
final class NotificationService
{
    private ?bool $tableExists = null;

    public function __construct(private Database $db) {}

    public function hasTable(): bool
    {
        if ($this->tableExists === null) {
            try {
                $this->db->one('SELECT 1 FROM tblNotifications LIMIT 1');
                $this->tableExists = true;
            } catch (\Throwable $e) {
                $this->tableExists = false;
            }
        }
        return $this->tableExists;
    }

    public function notify(int $userId, string $type, string $title, ?string $body = null, ?string $link = null, ?int $scheduleId = null): void
    {
        if ($userId <= 0 || !$this->hasTable()) {
            return;
        }
        $this->db->run(
            'INSERT INTO tblNotifications (user_id, type, title, body, link, schedule_id) VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $type, $title, $body, $link, $scheduleId]
        );
    }

    // Same notification for several people (duplicates removed).
    public function notifyMany(array $userIds, string $type, string $title, ?string $body = null, ?string $link = null, ?int $scheduleId = null): void
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        foreach ($ids as $id) {
            $this->notify($id, $type, $title, $body, $link, $scheduleId);
        }
    }

    // Every admin except the ones listed (usually just the actor).
    public function notifyAdmins(string $type, string $title, ?string $body = null, ?string $link = null, ?int $scheduleId = null, array $excludeIds = []): void
    {
        if (!$this->hasTable()) {
            return;
        }
        $rows = $this->db->all("SELECT user_id FROM tblUsers WHERE role = 'admin'");
        $exclude = array_map('intval', $excludeIds);
        $ids = [];
        foreach ($rows as $row) {
            $id = (int) $row['user_id'];
            if (!in_array($id, $exclude, true)) {
                $ids[] = $id;
            }
        }
        $this->notifyMany($ids, $type, $title, $body, $link, $scheduleId);
    }

    // The accounts a schedule belongs to: its creator plus any accounts
    // listed as organizers. Falls back to the creator alone when the
    // organizers table is missing (pre-migration 006).
    public function organizerIds(array $schedule): array
    {
        $ids = [(int) ($schedule['organizer_id'] ?? 0)];
        try {
            $rows = $this->db->all(
                'SELECT user_id FROM tblScheduleOrganizers WHERE schedule_id = ?',
                [(int) $schedule['schedule_id']]
            );
            foreach ($rows as $row) {
                $ids[] = (int) $row['user_id'];
            }
        } catch (\Throwable $e) {
            // No organizers table yet: creator only.
        }
        return array_values(array_unique(array_filter($ids, fn ($v) => $v > 0)));
    }

    // Tell a schedule's organizers (everyone but the actor).
    public function notifyOrganizers(array $schedule, int $actorId, string $type, string $title, ?string $body = null, ?string $link = null, bool $linkSchedule = true): void
    {
        $ids = array_values(array_filter(
            $this->organizerIds($schedule),
            fn ($id) => $id !== $actorId
        ));
        $this->notifyMany($ids, $type, $title, $body, $link, $linkSchedule && isset($schedule['schedule_id']) ? (int) $schedule['schedule_id'] : null);
    }

    // The house rule for a schedule change: when an admin acts, the
    // organizers hear about it; when anyone else acts, the admins hear
    // about it (their schedules to check) and the other organizers do too.
    // $linkSchedule = false for a deleted schedule, whose id no longer
    // exists to point at.
    public function notifyScheduleChange(array $schedule, int $actorId, bool $actorIsAdmin, string $type, string $title, ?string $body = null, ?string $link = null, bool $linkSchedule = true): void
    {
        $scheduleId = $linkSchedule && isset($schedule['schedule_id']) ? (int) $schedule['schedule_id'] : null;
        if ($actorIsAdmin) {
            $this->notifyOrganizers($schedule, $actorId, $type, $title, $body, $link, $linkSchedule);
        } else {
            $this->notifyAdmins($type, $title, $body, $link, $scheduleId, [$actorId]);
            $this->notifyOrganizers($schedule, $actorId, $type, $title, $body, $link, $linkSchedule);
        }
    }

    public function unreadCount(int $userId): int
    {
        if (!$this->hasTable()) {
            return 0;
        }
        $row = $this->db->one(
            'SELECT COUNT(*) AS n FROM tblNotifications WHERE user_id = ? AND is_read = 0',
            [$userId]
        );
        return (int) ($row['n'] ?? 0);
    }

    public function forUser(int $userId, int $limit = 50, int $offset = 0): array
    {
        if (!$this->hasTable()) {
            return [];
        }
        // The limit/offset are interpolated, not bound: native prepares
        // (this app disables emulated prepares) do not allow a placeholder
        // in LIMIT.
        $limit = max(1, $limit);
        $offset = max(0, $offset);
        return $this->db->all(
            'SELECT * FROM tblNotifications WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
            [$userId]
        );
    }

    public function totalCount(int $userId): int
    {
        if (!$this->hasTable()) {
            return 0;
        }
        $row = $this->db->one(
            'SELECT COUNT(*) AS n FROM tblNotifications WHERE user_id = ?',
            [$userId]
        );
        return (int) ($row['n'] ?? 0);
    }

    public function findForUser(int $userId, int $id): ?array
    {
        if (!$this->hasTable()) {
            return null;
        }
        return $this->db->one(
            'SELECT * FROM tblNotifications WHERE notification_id = ? AND user_id = ?',
            [$id, $userId]
        );
    }

    public function markRead(int $userId, int $id): void
    {
        if (!$this->hasTable()) {
            return;
        }
        $this->db->run(
            'UPDATE tblNotifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?',
            [$id, $userId]
        );
    }

    public function markAllRead(int $userId): void
    {
        if (!$this->hasTable()) {
            return;
        }
        $this->db->run(
            'UPDATE tblNotifications SET is_read = 1 WHERE user_id = ? AND is_read = 0',
            [$userId]
        );
    }
}

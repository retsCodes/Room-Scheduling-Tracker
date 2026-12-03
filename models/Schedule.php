<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;


final class Schedule
{
    public const RECURRENCE_TYPES = ['one_time', 'daily', 'weekly', 'monthly'];
    public const STATUSES = ['active', 'cancelled', 'archived'];

    public function __construct(private Database $db) {}

    private static ?bool $hasSection = null;

    // The section column is added by migration 004. Until it is run on a
    // database, every section feature degrades gracefully: no badge, no
    // filter options, and creates/updates simply skip the column.
    public function hasSectionColumn(): bool
    {
        if (self::$hasSection !== null) {
            return self::$hasSection;
        }
        try {
            if ($this->db->driver() === 'sqlite') {
                $cols = $this->db->all('PRAGMA table_info(tblSchedules)');
                self::$hasSection = (bool) array_filter(
                    $cols, fn ($c) => ($c['name'] ?? '') === 'section'
                );
            } else {
                self::$hasSection = $this->db->one(
                    "SHOW COLUMNS FROM tblSchedules LIKE 'section'"
                ) !== null;
            }
        } catch (\Throwable) {
            self::$hasSection = false;
        }
        return self::$hasSection;
    }

    public function distinctSections(): array
    {
        if (!$this->hasSectionColumn()) {
            return [];
        }
        try {
            $rows = $this->db->all(
                "SELECT DISTINCT section FROM tblSchedules WHERE section IS NOT NULL AND section <> '' ORDER BY section"
            );
            return array_column($rows, 'section');
        } catch (\Throwable) {
            return [];
        }
    }

    private static function normalizeSection(mixed $value): ?string
    {
        $section = trim((string) ($value ?? ''));
        return $section !== '' ? mb_substr($section, 0, 100) : null;
    }

    private static function lastDateExpr(): string
    {
        return "COALESCE(s.end_date, CASE WHEN s.recurrence_type = 'one_time' THEN s.start_date END)";
    }

    public function find(int $id): ?array
    {
        $lastDate = self::lastDateExpr();
        $row = $this->db->one(
            'SELECT s.*, r.room_name, m.map_name, u.username AS organizer_name,
                    CASE WHEN ' . $lastDate . ' IS NOT NULL AND ' . $lastDate . ' < ? THEN 1 ELSE 0 END AS is_finished
             FROM tblSchedules s
             JOIN tblRooms r ON r.room_id = s.room_id
             JOIN tblMaps m ON m.map_id = r.map_id
             JOIN tblUsers u ON u.user_id = s.organizer_id
             WHERE s.schedule_id = ?',
            [date('Y-m-d'), $id]
        );
        if ($row) {
            $row['days'] = $this->days($id);
        }
        return $row;
    }

    
    public function all(array $filters = []): array
    {
        $lastDate = self::lastDateExpr();
        $today = date('Y-m-d');
        $sql = 'SELECT s.*, r.room_name, m.map_name, u.username AS organizer_name,
                       CASE WHEN ' . $lastDate . ' IS NOT NULL AND ' . $lastDate . ' < ? THEN 1 ELSE 0 END AS is_finished
                FROM tblSchedules s
                JOIN tblRooms r ON r.room_id = s.room_id
                JOIN tblMaps m ON m.map_id = r.map_id
                JOIN tblUsers u ON u.user_id = s.organizer_id';
        $params = [$today];
        $where = [];
        if (!empty($filters['room_id'])) {
            $where[] = 's.room_id = ?';
            $params[] = (int) $filters['room_id'];
        }
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'active') {
                $where[] = "s.schedule_status = ? AND ($lastDate IS NULL OR $lastDate >= ?)";
                $params[] = 'active';
                $params[] = $today;
            } else {
                $where[] = 's.schedule_status = ?';
                $params[] = $filters['status'];
            }
        }
        if (!empty($filters['unconfirmed'])) {
            $where[] = "s.admin_confirmed = 0 AND s.schedule_status = 'active' AND ($lastDate IS NULL OR $lastDate >= ?)";
            $params[] = $today;
        }
        if (!empty($filters['organizer_id'])) {
            $where[] = 's.organizer_id = ?';
            $params[] = (int) $filters['organizer_id'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(s.schedule_title LIKE ? OR s.schedule_description LIKE ?)';
            $params[] = '%' . $filters['search'] . '%';
            $params[] = '%' . $filters['search'] . '%';
        }
        if (!empty($filters['section']) && $this->hasSectionColumn()) {
            $where[] = 's.section = ?';
            $params[] = $filters['section'];
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $rows = $this->db->all($sql . ' ORDER BY s.start_date DESC, s.start_time', $params);
        foreach ($rows as &$row) {
            $row['days'] = $this->days((int) $row['schedule_id']);
        }
        return $rows;
    }

    
    public function days(int $scheduleId): array
    {
        $rows = $this->db->all(
            'SELECT day_of_week FROM tblScheduleDays WHERE schedule_id = ? ORDER BY day_of_week',
            [$scheduleId]
        );
        return array_map(fn ($r) => (int) $r['day_of_week'], $rows);
    }

    public function create(array $data): int
    {
        $cols = ['organizer_id', 'room_id', 'schedule_title', 'schedule_description',
                 'recurrence_type', 'start_date', 'end_date', 'start_time', 'end_time',
                 'schedule_status'];
        $vals = [$data['organizer_id'], $data['room_id'], $data['schedule_title'],
             $data['schedule_description'] ?? null, $data['recurrence_type'],
             $data['start_date'], $data['end_date'] ?? null,
             $data['start_time'], $data['end_time'], $data['schedule_status'] ?? 'active'];
        if ($this->hasSectionColumn()) {
            $cols[] = 'section';
            $vals[] = self::normalizeSection($data['section'] ?? null);
        }
        $this->db->run(
            'INSERT INTO tblSchedules (' . implode(', ', $cols) . ') VALUES ('
            . implode(', ', array_fill(0, count($cols), '?')) . ')',
            $vals
        );
        $id = (int) $this->db->lastInsertId();
        $this->saveDays($id, $data['days'] ?? []);
        return $id;
    }

    public function update(int $id, array $data): void
    {
        $sets = ['room_id = ?', 'schedule_title = ?', 'schedule_description = ?',
             'recurrence_type = ?', 'start_date = ?', 'end_date = ?', 'start_time = ?',
             'end_time = ?', 'schedule_status = ?'];
        $params = [$data['room_id'], $data['schedule_title'], $data['schedule_description'] ?? null,
             $data['recurrence_type'], $data['start_date'], $data['end_date'] ?? null,
             $data['start_time'], $data['end_time'], $data['schedule_status'] ?? 'active'];
        if ($this->hasSectionColumn()) {
            $sets[] = 'section = ?';
            $params[] = self::normalizeSection($data['section'] ?? null);
        }
        $params[] = $id;
        $this->db->run(
            'UPDATE tblSchedules SET ' . implode(', ', $sets) . ' WHERE schedule_id = ?',
            $params
        );
        $this->saveDays($id, $data['days'] ?? []);
    }

    private function saveDays(int $scheduleId, array $days): void
    {
        $this->db->run('DELETE FROM tblScheduleDays WHERE schedule_id = ?', [$scheduleId]);
        foreach (array_unique(array_map('intval', $days)) as $day) {
            if ($day >= 1 && $day <= 7) {
                $this->db->run(
                    'INSERT INTO tblScheduleDays (schedule_id, day_of_week) VALUES (?, ?)',
                    [$scheduleId, $day]
                );
            }
        }
    }

    public function setStatus(int $id, string $status): void
    {
        $this->db->run(
            'UPDATE tblSchedules SET schedule_status = ? WHERE schedule_id = ?',
            [$status, $id]
        );
    }

    public function setConfirmed(int $id, bool $confirmed): void
    {
        $this->db->run(
            'UPDATE tblSchedules SET admin_confirmed = ? WHERE schedule_id = ?',
            [$confirmed ? 1 : 0, $id]
        );
    }

    public function delete(int $id): void
    {
        
        $this->db->run('DELETE FROM tblSchedules WHERE schedule_id = ?', [$id]);
    }
}

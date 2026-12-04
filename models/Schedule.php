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
    private static ?bool $hasBatch = null;

    // The batch_id column is added by migration 007. Until it is run,
    // bulk-upload features degrade gracefully: schedules are created without
    // a batch and batch filters simply match nothing.
    public function hasBatchColumn(): bool
    {
        if (self::$hasBatch !== null) {
            return self::$hasBatch;
        }
        try {
            if ($this->db->driver() === 'sqlite') {
                $cols = $this->db->all('PRAGMA table_info(tblSchedules)');
                self::$hasBatch = (bool) array_filter(
                    $cols, fn ($c) => ($c['name'] ?? '') === 'batch_id'
                );
            } else {
                self::$hasBatch = $this->db->one(
                    "SHOW COLUMNS FROM tblSchedules LIKE 'batch_id'"
                ) !== null;
            }
        } catch (\Throwable) {
            self::$hasBatch = false;
        }
        return self::$hasBatch;
    }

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

    private static ?bool $hasOrganizerText = null;
    private static ?bool $hasOrganizersTable = null;

    // Organizer data comes from migration 006. Until it is run, every
    // organizer feature degrades gracefully: no picker in the form, and
    // the creator's username is shown as the organizer.
    private static function organizerTextExists(Database $db): bool
    {
        if (self::$hasOrganizerText !== null) {
            return self::$hasOrganizerText;
        }
        try {
            if ($db->driver() === 'sqlite') {
                $cols = $db->all('PRAGMA table_info(tblSchedules)');
                self::$hasOrganizerText = (bool) array_filter(
                    $cols, fn ($c) => ($c['name'] ?? '') === 'organizer_text'
                );
            } else {
                self::$hasOrganizerText = $db->one(
                    "SHOW COLUMNS FROM tblSchedules LIKE 'organizer_text'"
                ) !== null;
            }
        } catch (\Throwable) {
            self::$hasOrganizerText = false;
        }
        return self::$hasOrganizerText;
    }

    private static function organizersTableExists(Database $db): bool
    {
        if (self::$hasOrganizersTable !== null) {
            return self::$hasOrganizersTable;
        }
        try {
            if ($db->driver() === 'sqlite') {
                self::$hasOrganizersTable = $db->one(
                    "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'tblScheduleOrganizers'"
                ) !== null;
            } else {
                self::$hasOrganizersTable = $db->one(
                    "SHOW TABLES LIKE 'tblScheduleOrganizers'"
                ) !== null;
            }
        } catch (\Throwable) {
            self::$hasOrganizersTable = false;
        }
        return self::$hasOrganizersTable;
    }

    public function hasOrganizerTextColumn(): bool
    {
        return self::organizerTextExists($this->db);
    }

    public function hasOrganizersTable(): bool
    {
        return self::organizersTableExists($this->db);
    }

    private static function normalizeOrganizerText(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));
        return $text !== '' ? mb_substr($text, 0, 255) : null;
    }

    // Shown organizer name: the text name wins when set, else the organizer
    // accounts' usernames, else the creator's username.
    public static function displayOrganizerName(array $row, array $accounts): string
    {
        $text = trim((string) ($row['organizer_text'] ?? ''));
        if ($text !== '') {
            return mb_substr($text, 0, 255);
        }
        if ($accounts) {
            return implode(', ', array_column($accounts, 'username'));
        }
        return (string) ($row['organizer_name'] ?? '');
    }

    // Adds organizer_accounts + display_organizer to each row (rows carry
    // schedule_id and organizer_name). Used by Schedule::all()/find() and by
    // ScheduleOccurrence::forDateRange so room details, history and the
    // availability list all show the same organizer name.
    public static function attachDisplayOrganizers(Database $db, array $rows): array
    {
        if (!$rows) {
            return $rows;
        }
        $ids = array_values(array_unique(array_map(fn ($r) => (int) $r['schedule_id'], $rows)));
        $texts = [];
        $accounts = [];
        try {
            if (self::organizerTextExists($db)) {
                $ph = implode(', ', array_fill(0, count($ids), '?'));
                foreach ($db->all(
                    "SELECT schedule_id, organizer_text FROM tblSchedules WHERE schedule_id IN ($ph)", $ids
                ) as $t) {
                    $texts[(int) $t['schedule_id']] = $t['organizer_text'];
                }
            }
            if (self::organizersTableExists($db)) {
                $ph = implode(', ', array_fill(0, count($ids), '?'));
                foreach ($db->all(
                    'SELECT so.schedule_id, u.user_id, u.username, u.role
                     FROM tblScheduleOrganizers so JOIN tblUsers u ON u.user_id = so.user_id
                     WHERE so.schedule_id IN (' . $ph . ') ORDER BY u.username',
                    $ids
                ) as $a) {
                    $accounts[(int) $a['schedule_id']][] = $a;
                }
            }
        } catch (\Throwable) {
            // Fall through: display names fall back to the creator.
        }
        foreach ($rows as &$row) {
            $sid = (int) $row['schedule_id'];
            $row['organizer_accounts'] = $accounts[$sid] ?? [];
            $row['organizer_text'] = $texts[$sid] ?? ($row['organizer_text'] ?? null);
            $row['display_organizer'] = self::displayOrganizerName($row, $row['organizer_accounts']);
        }
        return $rows;
    }

    public function organizerUserIds(int $scheduleId): array
    {
        if (!$this->hasOrganizersTable()) {
            return [];
        }
        try {
            return array_map(fn ($r) => (int) $r['user_id'], $this->db->all(
                'SELECT user_id FROM tblScheduleOrganizers WHERE schedule_id = ? ORDER BY user_id',
                [$scheduleId]
            ));
        } catch (\Throwable) {
            return [];
        }
    }

    public function syncOrganizers(int $scheduleId, array $userIds): void
    {
        if (!$this->hasOrganizersTable()) {
            return;
        }
        $this->db->run('DELETE FROM tblScheduleOrganizers WHERE schedule_id = ?', [$scheduleId]);
        foreach (array_unique(array_map('intval', $userIds)) as $uid) {
            if ($uid > 0) {
                $this->db->run(
                    'INSERT INTO tblScheduleOrganizers (schedule_id, user_id) VALUES (?, ?)',
                    [$scheduleId, $uid]
                );
            }
        }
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
            $row = self::attachDisplayOrganizers($this->db, [$row])[0];
        }
        return $row;
    }

    
    public function all(array $filters = [], int $limit = 0, int $offset = 0): array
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
        $where = $this->filterWhere($filters, $params, $today, $lastDate);
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY s.start_date DESC, s.start_time';
        if ($limit > 0) {
            $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, (int) $offset);
        }
        $rows = $this->db->all($sql, $params);
        foreach ($rows as &$row) {
            $row['days'] = $this->days((int) $row['schedule_id']);
        }
        return self::attachDisplayOrganizers($this->db, $rows);
    }

    // How many schedules match all()'s filters — the paginated total.
    public function countAll(array $filters = []): int
    {
        $lastDate = self::lastDateExpr();
        $today = date('Y-m-d');
        $params = [];
        $where = $this->filterWhere($filters, $params, $today, $lastDate);
        $sql = 'SELECT COUNT(*) AS n
                FROM tblSchedules s
                JOIN tblRooms r ON r.room_id = s.room_id
                JOIN tblMaps m ON m.map_id = r.map_id
                JOIN tblUsers u ON u.user_id = s.organizer_id';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $row = $this->db->one($sql, $params);
        return (int) ($row['n'] ?? 0);
    }

    // The WHERE clause + bound params for all()'s filters, shared with
    // countAll() so the paginated total matches the listed rows.
    private function filterWhere(array $filters, array &$params, string $today, string $lastDate): array
    {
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
        if (!empty($filters['batch_id']) && $this->hasBatchColumn()) {
            $where[] = 's.batch_id = ?';
            $params[] = (int) $filters['batch_id'];
        }
        return $where;
    }

    // Newest schedules first, for the admin dashboard's "recently added"
    // list.
    public function recentlyCreated(int $limit = 5): array
    {
        $lastDate = self::lastDateExpr();
        $today = date('Y-m-d');
        $rows = $this->db->all(
            'SELECT s.*, r.room_name, m.map_name, u.username AS organizer_name,
                    CASE WHEN ' . $lastDate . ' IS NOT NULL AND ' . $lastDate . ' < ? THEN 1 ELSE 0 END AS is_finished
             FROM tblSchedules s
             JOIN tblRooms r ON r.room_id = s.room_id
             JOIN tblMaps m ON m.map_id = r.map_id
             JOIN tblUsers u ON u.user_id = s.organizer_id
             ORDER BY s.created_at DESC, s.schedule_id DESC LIMIT ' . max(1, (int) $limit),
            [$today]
        );
        foreach ($rows as &$row) {
            $row['days'] = $this->days((int) $row['schedule_id']);
        }
        return self::attachDisplayOrganizers($this->db, $rows);
    }

    // Confirm every schedule that is still waiting (same set as the
    // 'unconfirmed' filter). Returns how many were confirmed. The date
    // expression is written without the s. alias: this is an UPDATE, not
    // a SELECT from an aliased table, so s.end_date would be invalid.
    public function confirmAllUnconfirmed(): int
    {
        $lastDate = "COALESCE(end_date, CASE WHEN recurrence_type = 'one_time' THEN start_date END)";
        $today = date('Y-m-d');
        return $this->db->run(
            "UPDATE tblSchedules SET admin_confirmed = 1
             WHERE admin_confirmed = 0 AND schedule_status = 'active'
               AND ($lastDate IS NULL OR $lastDate >= ?)",
            [$today]
        );
    }

    // Schedules this user handles: they created it (organizer_id) or are a
    // listed organizer account on it. Shown on the admin's user view and on
    // the user's own profile. Until migration 006 runs there is no
    // organizers table, so only the creator matches.
    public function handledBy(int $userId): array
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
        if (self::organizersTableExists($this->db)) {
            $sql .= ' WHERE (s.organizer_id = ? OR EXISTS (
                          SELECT 1 FROM tblScheduleOrganizers so
                          WHERE so.schedule_id = s.schedule_id AND so.user_id = ?))';
            $params[] = $userId;
            $params[] = $userId;
        } else {
            $sql .= ' WHERE s.organizer_id = ?';
            $params[] = $userId;
        }
        $rows = $this->db->all($sql . ' ORDER BY s.start_date DESC, s.start_time', $params);
        foreach ($rows as &$row) {
            $row['days'] = $this->days((int) $row['schedule_id']);
        }
        return self::attachDisplayOrganizers($this->db, $rows);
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
        if ($this->hasOrganizerTextColumn()) {
            $cols[] = 'organizer_text';
            $vals[] = self::normalizeOrganizerText($data['organizer_text'] ?? null);
        }
        if ($this->hasBatchColumn() && array_key_exists('batch_id', $data)) {
            $cols[] = 'batch_id';
            $vals[] = $data['batch_id'] ? (int) $data['batch_id'] : null;
        }
        if (array_key_exists('admin_confirmed', $data)) {
            $cols[] = 'admin_confirmed';
            $vals[] = !empty($data['admin_confirmed']) ? 1 : 0;
        }
        $this->db->run(
            'INSERT INTO tblSchedules (' . implode(', ', $cols) . ') VALUES ('
            . implode(', ', array_fill(0, count($cols), '?')) . ')',
            $vals
        );
        $id = (int) $this->db->lastInsertId();
        $this->saveDays($id, $data['days'] ?? []);
        if (array_key_exists('organizer_ids', $data)) {
            $this->syncOrganizers($id, $data['organizer_ids']);
        }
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
        if (array_key_exists('organizer_text', $data) && $this->hasOrganizerTextColumn()) {
            $sets[] = 'organizer_text = ?';
            $params[] = self::normalizeOrganizerText($data['organizer_text']);
        }
        if (array_key_exists('batch_id', $data) && $this->hasBatchColumn()) {
            $sets[] = 'batch_id = ?';
            $params[] = $data['batch_id'] ? (int) $data['batch_id'] : null;
        }
        $params[] = $id;
        $this->db->run(
            'UPDATE tblSchedules SET ' . implode(', ', $sets) . ' WHERE schedule_id = ?',
            $params
        );
        $this->saveDays($id, $data['days'] ?? []);
        if (array_key_exists('organizer_ids', $data)) {
            $this->syncOrganizers($id, $data['organizer_ids']);
        }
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

    // Change who organizes a schedule: the display text name and the
    // listed organizer accounts — the same two fields the single schedule
    // form edits, here used by the bulk group's Edit page to apply them
    // to every schedule in the group at once. The creator (organizer_id)
    // is left alone, exactly like the single form. Degrades gracefully
    // until migration 006 runs (nothing to update yet).
    public function setOrganizer(int $id, ?string $organizerText, array $organizerIds): void
    {
        if ($this->hasOrganizerTextColumn()) {
            $this->db->run(
                'UPDATE tblSchedules SET organizer_text = ? WHERE schedule_id = ?',
                [self::normalizeOrganizerText($organizerText), $id]
            );
        }
        $this->syncOrganizers($id, $organizerIds);
    }

    public function setConfirmed(int $id, bool $confirmed): void
    {
        $this->db->run(
            'UPDATE tblSchedules SET admin_confirmed = ? WHERE schedule_id = ?',
            [$confirmed ? 1 : 0, $id]
        );
    }

    public function countUnconfirmedInBatch(int $batchId): int
    {
        $row = $this->db->one(
            'SELECT COUNT(*) AS n FROM tblSchedules WHERE batch_id = ? AND admin_confirmed = 0',
            [$batchId]
        );
        return (int) ($row['n'] ?? 0);
    }

    // Confirm every unconfirmed schedule in a batch at once. Returns how
    // many were confirmed.
    public function confirmBatch(int $batchId): int
    {
        return $this->db->run(
            'UPDATE tblSchedules SET admin_confirmed = 1 WHERE batch_id = ? AND admin_confirmed = 0',
            [$batchId]
        );
    }

    public function setBatch(int $id, ?int $batchId): void
    {
        if (!$this->hasBatchColumn()) {
            return;
        }
        $this->db->run(
            'UPDATE tblSchedules SET batch_id = ? WHERE schedule_id = ?',
            [$batchId, $id]
        );
    }

    public function delete(int $id): void
    {
        
        $this->db->run('DELETE FROM tblSchedules WHERE schedule_id = ?', [$id]);
    }
}

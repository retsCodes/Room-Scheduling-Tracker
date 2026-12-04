<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

// One row per uploaded Excel file (round 26, bulk schedule uploads). The
// schedules created from that file link to it through tblSchedules.batch_id,
// so the whole group can be viewed, edited and deleted together.
final class ScheduleBatch
{
    private static ?bool $hasSkipped = null;

    public function __construct(private Database $db) {}

    public function create(array $data): int
    {
        if ($this->hasSkippedColumn() && array_key_exists('skipped_json', $data)) {
            $this->db->run(
                'INSERT INTO tblScheduleBatches (uploaded_by, source_filename, instructor_name, skipped_json) VALUES (?, ?, ?, ?)',
                [$data['uploaded_by'], $data['source_filename'], $data['instructor_name'] ?? null, $data['skipped_json']]
            );
        } else {
            $this->db->run(
                'INSERT INTO tblScheduleBatches (uploaded_by, source_filename, instructor_name) VALUES (?, ?, ?)',
                [$data['uploaded_by'], $data['source_filename'], $data['instructor_name'] ?? null]
            );
        }
        return (int) $this->db->lastInsertId();
    }

    // Change the group's instructor name (the text shown on the group
    // page and the batch list). The schedules' organizer text is updated
    // separately by Schedule::setOrganizer so the two stay in sync.
    public function update(int $id, array $data): void
    {
        $text = trim((string) ($data['instructor_name'] ?? ''));
        $this->db->run(
            'UPDATE tblScheduleBatches SET instructor_name = ? WHERE batch_id = ?',
            [$text !== '' ? mb_substr($text, 0, 255) : null, $id]
        );
    }

    // Rows the upload skipped, kept on the batch (migration 008) so they
    // can be retried once their rooms exist. Until the migration runs the
    // column is absent and skipped rows are simply not stored.
    public function hasSkippedColumn(): bool
    {
        if (self::$hasSkipped !== null) {
            return self::$hasSkipped;
        }
        try {
            if ($this->db->driver() === 'sqlite') {
                $cols = $this->db->all('PRAGMA table_info(tblScheduleBatches)');
                self::$hasSkipped = (bool) array_filter(
                    $cols, fn ($c) => ($c['name'] ?? '') === 'skipped_json'
                );
            } else {
                self::$hasSkipped = $this->db->one(
                    "SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tblScheduleBatches'
                       AND COLUMN_NAME = 'skipped_json'"
                )['c'] > 0;
            }
        } catch (\Throwable) {
            self::$hasSkipped = false;
        }
        return self::$hasSkipped;
    }

    public function updateSkipped(int $id, array $skipped): void
    {
        if (!$this->hasSkippedColumn()) {
            return;
        }
        $this->db->run(
            'UPDATE tblScheduleBatches SET skipped_json = ? WHERE batch_id = ?',
            [empty($skipped) ? null : json_encode($skipped), $id]
        );
    }

    public function find(int $id): ?array
    {
        $row = $this->db->one(
            'SELECT b.*, u.username AS uploader_name
             FROM tblScheduleBatches b JOIN tblUsers u ON u.user_id = b.uploaded_by
             WHERE b.batch_id = ?',
            [$id]
        );
        if ($row === null) {
            return null;
        }
        $row['schedule_count'] = $this->countSchedules($id);
        $row['skipped'] = self::decodeSkipped($row['skipped_json'] ?? null);
        return $row;
    }

    // The stored skipped rows, as an array (empty when none were stored or
    // the column predates migration 008).
    public static function decodeSkipped(mixed $json): array
    {
        if (!is_string($json) || trim($json) === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    // Batches the user may see: admins see all; everyone else sees batches
    // they uploaded, or batches holding a schedule they created or organize.
    // Each row also carries schedule_count and unconfirmed_count (the
    // second is what the admin dashboard's bulk section watches).
    public function allForUser(int $userId, bool $isAdmin, int $limit = 0, int $offset = 0): array
    {
        $select = 'SELECT b.*, u.username AS uploader_name,
                        (SELECT COUNT(*) FROM tblSchedules s WHERE s.batch_id = b.batch_id) AS schedule_count,
                        (SELECT COUNT(*) FROM tblSchedules s WHERE s.batch_id = b.batch_id AND s.admin_confirmed = 0) AS unconfirmed_count
                 FROM tblScheduleBatches b JOIN tblUsers u ON u.user_id = b.uploaded_by';
        $order = ' ORDER BY b.created_at DESC, b.batch_id DESC';
        $page = $limit > 0 ? ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, (int) $offset) : '';
        if ($isAdmin) {
            return $this->db->all($select . $order . $page);
        }
        return $this->db->all(
            $select . '
             WHERE b.uploaded_by = ?
                OR EXISTS (
                    SELECT 1 FROM tblSchedules s
                    WHERE s.batch_id = b.batch_id
                      AND (s.organizer_id = ?
                           OR EXISTS (SELECT 1 FROM tblScheduleOrganizers so
                                      WHERE so.schedule_id = s.schedule_id AND so.user_id = ?))
                )' . $order . $page,
            [$userId, $userId, $userId]
        );
    }

    // How many batches allForUser() would return — the paginated total.
    public function countForUser(int $userId, bool $isAdmin): int
    {
        if ($isAdmin) {
            $row = $this->db->one('SELECT COUNT(*) AS n FROM tblScheduleBatches');
            return (int) ($row['n'] ?? 0);
        }
        $row = $this->db->one(
            'SELECT COUNT(*) AS n FROM tblScheduleBatches b
             WHERE b.uploaded_by = ?
                OR EXISTS (
                    SELECT 1 FROM tblSchedules s
                    WHERE s.batch_id = b.batch_id
                      AND (s.organizer_id = ?
                           OR EXISTS (SELECT 1 FROM tblScheduleOrganizers so
                                      WHERE so.schedule_id = s.schedule_id AND so.user_id = ?))
                )',
            [$userId, $userId, $userId]
        );
        return (int) ($row['n'] ?? 0);
    }

    // How many upload groups still have at least one unconfirmed
    // schedule — the admin dashboard's "bulk groups waiting" stat.
    public function countAwaiting(): int
    {
        $row = $this->db->one(
            'SELECT COUNT(*) AS n FROM tblScheduleBatches b
             WHERE EXISTS (SELECT 1 FROM tblSchedules s WHERE s.batch_id = b.batch_id AND s.admin_confirmed = 0)'
        );
        return (int) ($row['n'] ?? 0);
    }

    public function countSchedules(int $id): int
    {
        $row = $this->db->one(
            'SELECT COUNT(*) AS c FROM tblSchedules WHERE batch_id = ?',
            [$id]
        );
        return (int) ($row['c'] ?? 0);
    }

    // The user is an organizer of at least one schedule in this batch
    // (creator, or a listed organizer account).
    public function isOrganizerOfAny(int $batchId, int $userId): bool
    {
        $row = $this->db->one(
            'SELECT 1 FROM tblSchedules s
             WHERE s.batch_id = ?
               AND (s.organizer_id = ?
                    OR EXISTS (SELECT 1 FROM tblScheduleOrganizers so
                               WHERE so.schedule_id = s.schedule_id AND so.user_id = ?))
             LIMIT 1',
            [$batchId, $userId, $userId]
        );
        return $row !== null;
    }

    public function canView(array $batch, int $userId, bool $isAdmin): bool
    {
        if ($isAdmin || (int) $batch['uploaded_by'] === $userId) {
            return true;
        }
        return $this->isOrganizerOfAny((int) $batch['batch_id'], $userId);
    }

    // Deleting a group, adding to it or removing a schedule from it is for
    // the uploader and admins only.
    public function canManage(array $batch, int $userId, bool $isAdmin): bool
    {
        return $isAdmin || (int) $batch['uploaded_by'] === $userId;
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM tblScheduleBatches WHERE batch_id = ?', [$id]);
    }
}

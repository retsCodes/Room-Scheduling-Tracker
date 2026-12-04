<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

// One row per uploaded Excel file (round 26, bulk schedule uploads). The
// schedules created from that file link to it through tblSchedules.batch_id,
// so the whole group can be viewed, edited and deleted together.
final class ScheduleBatch
{
    public function __construct(private Database $db) {}

    public function create(array $data): int
    {
        $this->db->run(
            'INSERT INTO tblScheduleBatches (uploaded_by, source_filename, instructor_name) VALUES (?, ?, ?)',
            [$data['uploaded_by'], $data['source_filename'], $data['instructor_name'] ?? null]
        );
        return (int) $this->db->lastInsertId();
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
        return $row;
    }

    // Batches the user may see: admins see all; everyone else sees batches
    // they uploaded, or batches holding a schedule they created or organize.
    public function allForUser(int $userId, bool $isAdmin): array
    {
        if ($isAdmin) {
            $rows = $this->db->all(
                'SELECT b.*, u.username AS uploader_name,
                        (SELECT COUNT(*) FROM tblSchedules s WHERE s.batch_id = b.batch_id) AS schedule_count
                 FROM tblScheduleBatches b JOIN tblUsers u ON u.user_id = b.uploaded_by
                 ORDER BY b.created_at DESC, b.batch_id DESC'
            );
            return $rows;
        }
        $rows = $this->db->all(
            'SELECT b.*, u.username AS uploader_name,
                    (SELECT COUNT(*) FROM tblSchedules s WHERE s.batch_id = b.batch_id) AS schedule_count
             FROM tblScheduleBatches b JOIN tblUsers u ON u.user_id = b.uploaded_by
             WHERE b.uploaded_by = ?
                OR EXISTS (
                    SELECT 1 FROM tblSchedules s
                    WHERE s.batch_id = b.batch_id
                      AND (s.organizer_id = ?
                           OR EXISTS (SELECT 1 FROM tblScheduleOrganizers so
                                      WHERE so.schedule_id = s.schedule_id AND so.user_id = ?))
                )
             ORDER BY b.created_at DESC, b.batch_id DESC',
            [$userId, $userId, $userId]
        );
        return $rows;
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

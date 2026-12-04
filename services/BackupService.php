<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

// Backup & restore for the whole database (admin only).
//
// A backup is one JSON file with every row of every data table, in
// dependency order. Sessions are NOT included — they are transient, and
// leaving them out means restoring a backup never logs the admin out.
// Room and profile photos are files under uploads/, not rows, so they are
// not in the backup either; copy that folder separately if it matters.
//
// Restore replaces everything: it deletes all rows from the data tables
// and inserts the backup's rows, in one transaction, so a failed restore
// leaves the database exactly as it was.
final class BackupService
{
    // Tables a backup may lack because they were added after it was made
    // (they restore empty). Everything else must be present.
    public const OPTIONAL_TABLES = [
        'tblHelpdeskTickets',
        'tblHelpdeskReplies',
    ];

    // Dependency order: a row's parents always come before it.
    public const TABLES = [
        'tblUsers',
        'tblMaps',
        'tblRooms',
        'tblScheduleBatches',
        'tblSchedules',
        'tblScheduleDays',
        'tblScheduleExceptions',
        'tblScheduleOccurrences',
        'tblScheduleOrganizers',
        'tblNotifications',
        'tblHelpdeskTickets',
        'tblHelpdeskReplies',
    ];

    public const LABELS = [
        'tblUsers' => 'Users',
        'tblMaps' => 'Maps',
        'tblRooms' => 'Rooms',
        'tblScheduleBatches' => 'Bulk upload groups',
        'tblSchedules' => 'Schedules',
        'tblScheduleDays' => 'Schedule days',
        'tblScheduleExceptions' => 'Exceptions',
        'tblScheduleOccurrences' => 'Occurrences',
        'tblScheduleOrganizers' => 'Organizer links',
        'tblNotifications' => 'Notifications',
        'tblHelpdeskTickets' => 'Helpdesk tickets',
        'tblHelpdeskReplies' => 'Helpdesk replies',
    ];

    // PHP's default upload limit is 2 MB; a backup of this system is far
    // smaller (the full sample set is ~40 KB), so this is a generous cap.
    public const MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(private Database $db) {}

    // How many rows each data table has right now (tables that do not
    // exist yet — before their migration runs — are left out).
    public function counts(): array
    {
        $counts = [];
        foreach (self::TABLES as $table) {
            if (!$this->tableExists($table)) {
                continue;
            }
            $counts[$table] = (int) ($this->db->one("SELECT COUNT(*) AS c FROM $table")['c'] ?? 0);
        }
        return $counts;
    }

    // The whole database as one array, ready for json_encode.
    public function export(): array
    {
        $tables = [];
        foreach (self::TABLES as $table) {
            if (!$this->tableExists($table)) {
                continue;
            }
            $tables[$table] = $this->db->all("SELECT * FROM $table");
        }
        return [
            'app' => 'Room Scheduling Tracker',
            'version' => 1,
            'exported_at' => date('Y-m-d H:i:s'),
            'driver' => $this->db->driver(),
            'tables' => $tables,
        ];
    }

    // Checks a decoded backup file. Returns [error, tables]: error is null
    // on success and tables is the data in dependency order, unknown tables
    // dropped. A backup from a newer version restores the tables this
    // version knows about and ignores the rest.
    public function validate(mixed $data): array
    {
        if (!is_array($data)) {
            return ['That file is not a backup (it is not a JSON object).', []];
        }
        if (($data['app'] ?? '') !== 'Room Scheduling Tracker') {
            return ['That file is not a Room Scheduling Tracker backup.', []];
        }
        if (!isset($data['tables']) || !is_array($data['tables'])) {
            return ['That file has no data in it (no "tables" section).', []];
        }
        $tables = [];
        foreach (self::TABLES as $table) {
            if (!isset($data['tables'][$table]) || !is_array($data['tables'][$table])) {
                // Tables added after the backup was made (helpdesk, round 49)
                // are allowed to be missing — they restore empty.
                if (in_array($table, self::OPTIONAL_TABLES, true)) {
                    $tables[$table] = [];
                    continue;
                }
                return ["That backup is missing the $table data.", []];
            }
            foreach ($data['tables'][$table] as $row) {
                if (!is_array($row)) {
                    return ["The $table data in that backup is malformed.", []];
                }
                foreach ($row as $value) {
                    if ($value !== null && !is_scalar($value)) {
                        return ["The $table data in that backup has a value this system cannot store.", []];
                    }
                }
            }
            $tables[$table] = array_values($data['tables'][$table]);
        }
        return [null, $tables];
    }

    // Replaces every data table with the backup's rows. Runs in one
    // transaction: any failure rolls everything back and re-enables
    // foreign keys. Returns the restored row count per table. A table
    // that does not exist in this database yet (its migration has not
    // run) is skipped, and a backup that predates a table restores it
    // empty.
    public function restore(array $tables): array
    {
        $present = array_values(array_filter(self::TABLES, fn ($t) => $this->tableExists($t)));
        $columns = [];
        foreach ($present as $table) {
            $columns[$table] = $this->columns($table);
        }
        $restored = [];
        $this->db->begin();
        try {
            $this->foreignKeys(false);
            foreach (array_reverse($present) as $table) {
                $this->db->run("DELETE FROM $table");
            }
            foreach ($present as $table) {
                $count = 0;
                foreach ($tables[$table] as $row) {
                    // Only columns this version of the table actually has.
                    $row = array_intersect_key($row, array_flip($columns[$table]));
                    if ($row === []) {
                        continue;
                    }
                    $cols = array_keys($row);
                    $placeholders = implode(', ', array_fill(0, count($cols), '?'));
                    $this->db->run(
                        'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . $placeholders . ')',
                        array_values($row)
                    );
                    $count++;
                }
                $restored[$table] = $count;
            }
            $this->foreignKeys(true);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            $this->foreignKeys(true);
            throw $e;
        }
        return $restored;
    }

    // Whether a table exists in this database. A table whose migration has
    // not run yet is skipped by export and restore instead of crashing.
    private array $tableExistsCache = [];

    private function tableExists(string $table): bool
    {
        if (!array_key_exists($table, $this->tableExistsCache)) {
            try {
                $this->db->one("SELECT 1 FROM $table LIMIT 1");
                $this->tableExistsCache[$table] = true;
            } catch (\Throwable $e) {
                $this->tableExistsCache[$table] = false;
            }
        }
        return $this->tableExistsCache[$table];
    }

    private function foreignKeys(bool $on): void
    {
        if ($this->db->driver() === 'sqlite') {
            $this->db->run('PRAGMA foreign_keys = ' . ($on ? 'ON' : 'OFF'));
        } else {
            $this->db->run('SET FOREIGN_KEY_CHECKS = ' . ($on ? '1' : '0'));
        }
    }

    // The columns a table has in this database (so a backup from another
    // version never trips on a column that does not exist here).
    private function columns(string $table): array
    {
        if ($this->db->driver() === 'sqlite') {
            $rows = $this->db->all("PRAGMA table_info($table)");
            return array_map(fn ($r) => $r['name'], $rows);
        }
        $rows = $this->db->all("SHOW COLUMNS FROM $table");
        return array_map(fn ($r) => $r['Field'], $rows);
    }
}

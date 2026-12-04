<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Services\BackupService;

// Backup & restore, admin only.
//
// Export downloads the whole database as one JSON file. Import restores
// one: it replaces every data table with the backup's rows, in a single
// transaction, so a failed restore changes nothing. Sessions are not part
// of a backup, so the admin stays logged in through a restore.
final class BackupController
{
    public function __construct(private BackupService $backup) {}

    public function index(): void
    {
        Auth::requireAdmin();
        view('admin/backup', [
            'title' => 'Backup & Restore',
            'layout' => 'admin',
            'counts' => $this->backup->counts(),
        ]);
    }

    public function export(): void
    {
        Auth::requireAdmin();
        $data = $this->backup->export();
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="rst-backup-' . date('Ymd-His') . '.json"');
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function import(): void
    {
        Auth::requireAdmin();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('admin/backup');
        }
        if (empty($_POST['confirm_restore'])) {
            flash('error', 'Tick the confirmation box to restore a backup.');
            redirect('admin/backup');
        }
        $file = $_FILES['backup'] ?? null;
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $tooBig = $file !== null && ($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE;
            flash('error', $tooBig ? 'That file is over the 2 MB upload limit.' : 'Choose a backup file first.');
            redirect('admin/backup');
        }
        if ((int) $file['size'] > BackupService::MAX_BYTES) {
            flash('error', 'That file is over the 2 MB limit.');
            redirect('admin/backup');
        }
        $raw = file_get_contents((string) $file['tmp_name']);
        if ($raw === false) {
            flash('error', 'Could not read that file.');
            redirect('admin/backup');
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            flash('error', 'That file is not a valid backup (not JSON).');
            redirect('admin/backup');
        }
        [$error, $tables] = $this->backup->validate($data);
        if ($error !== null) {
            flash('error', $error);
            redirect('admin/backup');
        }
        try {
            $restored = $this->backup->restore($tables);
        } catch (\Throwable $e) {
            flash('error', 'Restore failed — nothing was changed: ' . $e->getMessage());
            redirect('admin/backup');
        }
        $parts = [];
        foreach ($restored as $table => $n) {
            $parts[] = $n . ' ' . BackupService::LABELS[$table];
        }
        flash('success', 'Backup restored: ' . implode(', ', $parts) . '.');
        redirect('admin');
    }
}

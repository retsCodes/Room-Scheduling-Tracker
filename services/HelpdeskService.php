<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

// Helpdesk (round 49): people who can make schedules message the admins
// through the system, and the admins get a notification for each new
// message and each reply. A ticket is one conversation: the original
// message plus the replies under it. Admins see every ticket; anyone else
// sees only their own.
//
// The service degrades gracefully until migration 010 runs: hasTables()
// is false and every read returns empty, so the controller can show a
// "not set up yet" message instead of crashing.
final class HelpdeskService
{
    private ?bool $tablesExist = null;

    public function __construct(private Database $db) {}

    public function hasTables(): bool
    {
        if ($this->tablesExist === null) {
            try {
                $this->db->one('SELECT 1 FROM tblHelpdeskTickets LIMIT 1');
                $this->tablesExist = true;
            } catch (\Throwable $e) {
                $this->tablesExist = false;
            }
        }
        return $this->tablesExist;
    }

    public function create(int $userId, string $subject, string $message): int
    {
        $this->db->run(
            'INSERT INTO tblHelpdeskTickets (user_id, subject, message) VALUES (?, ?, ?)',
            [$userId, $subject, $message]
        );
        return (int) $this->db->lastInsertId();
    }

    // Tickets for the list. Admins see everything with the sender's name;
    // anyone else sees only their own. Each row also carries the reply
    // count and who wrote the latest reply (null = no replies yet), so the
    // list can say whether a ticket is waiting on an admin.
    public function allForUser(int $userId, bool $isAdmin, int $limit = 20, int $offset = 0): array
    {
        if (!$this->hasTables()) {
            return [];
        }
        $limit = max(1, $limit);
        $offset = max(0, $offset);
        $params = [];
        $where = $isAdmin ? '' : 'WHERE t.user_id = ?';
        if (!$isAdmin) {
            $params[] = $userId;
        }
        return $this->db->all(
            'SELECT t.*, u.username,
                    (SELECT COUNT(*) FROM tblHelpdeskReplies r WHERE r.ticket_id = t.ticket_id) AS replies,
                    (SELECT u2.role FROM tblHelpdeskReplies r JOIN tblUsers u2 ON u2.user_id = r.user_id
                      WHERE r.ticket_id = t.ticket_id ORDER BY r.created_at DESC, r.reply_id DESC LIMIT 1) AS last_reply_role,
                    (SELECT r.user_id FROM tblHelpdeskReplies r
                      WHERE r.ticket_id = t.ticket_id ORDER BY r.created_at DESC, r.reply_id DESC LIMIT 1) AS last_reply_by
             FROM tblHelpdeskTickets t JOIN tblUsers u ON u.user_id = t.user_id '
            . $where . ' ORDER BY t.updated_at DESC, t.ticket_id DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
            $params
        );
    }

    public function countForUser(int $userId, bool $isAdmin): int
    {
        if (!$this->hasTables()) {
            return 0;
        }
        $row = $isAdmin
            ? $this->db->one('SELECT COUNT(*) AS n FROM tblHelpdeskTickets')
            : $this->db->one('SELECT COUNT(*) AS n FROM tblHelpdeskTickets WHERE user_id = ?', [$userId]);
        return (int) ($row['n'] ?? 0);
    }

    // Open tickets waiting on an admin reply (for the sidebar badge).
    public function awaitingAdminCount(): int
    {
        if (!$this->hasTables()) {
            return 0;
        }
        $row = $this->db->one(
            "SELECT COUNT(*) AS n FROM tblHelpdeskTickets t
             WHERE t.status = 'open' AND (
               NOT EXISTS (SELECT 1 FROM tblHelpdeskReplies r WHERE r.ticket_id = t.ticket_id)
               OR EXISTS (
                 SELECT 1 FROM tblHelpdeskReplies r JOIN tblUsers u ON u.user_id = r.user_id
                 WHERE r.ticket_id = t.ticket_id AND u.role <> 'admin'
                 AND r.created_at = (SELECT MAX(created_at) FROM tblHelpdeskReplies WHERE ticket_id = t.ticket_id)
               )
             )"
        );
        return (int) ($row['n'] ?? 0);
    }

    public function find(int $id): ?array
    {
        if (!$this->hasTables()) {
            return null;
        }
        return $this->db->one(
            'SELECT t.*, u.username FROM tblHelpdeskTickets t JOIN tblUsers u ON u.user_id = t.user_id WHERE t.ticket_id = ?',
            [$id]
        );
    }

    public function replies(int $ticketId): array
    {
        if (!$this->hasTables()) {
            return [];
        }
        return $this->db->all(
            'SELECT r.*, u.username, u.role FROM tblHelpdeskReplies r JOIN tblUsers u ON u.user_id = r.user_id
             WHERE r.ticket_id = ? ORDER BY r.created_at ASC, r.reply_id ASC',
            [$ticketId]
        );
    }

    public function reply(int $ticketId, int $userId, string $message): int
    {
        $this->db->run(
            'INSERT INTO tblHelpdeskReplies (ticket_id, user_id, message) VALUES (?, ?, ?)',
            [$ticketId, $userId, $message]
        );
        $id = (int) $this->db->lastInsertId();
        // Any reply reopens a closed ticket — the conversation is alive again.
        $this->db->run(
            "UPDATE tblHelpdeskTickets SET status = 'open', updated_at = CURRENT_TIMESTAMP WHERE ticket_id = ?",
            [$ticketId]
        );
        return $id;
    }

    public function setStatus(int $ticketId, string $status): void
    {
        $this->db->run(
            'UPDATE tblHelpdeskTickets SET status = ? WHERE ticket_id = ?',
            [$status, $ticketId]
        );
    }
}

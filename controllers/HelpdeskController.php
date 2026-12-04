<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Services\HelpdeskService;
use App\Services\NotificationService;

// Helpdesk (round 49): anyone who can make schedules can message the
// admins through the system. Admins see every ticket and get a
// notification for each new message and each reply; the sender gets one
// when an admin replies. Plain students (read-only) cannot use it.
//
// Until migration 010 runs, the helpdesk tables do not exist and every
// action here shows a "not set up yet" message instead of crashing.
final class HelpdeskController
{
    public function __construct(private HelpdeskService $helpdesk, private NotificationService $notif) {}

    private function requireSetup(): bool
    {
        if ($this->helpdesk->hasTables()) {
            return true;
        }
        flash('error', 'Helpdesk is not set up yet — run database/migrations/010_add_helpdesk_tables.sql on the database.');
        redirect('');
        return false;
    }

    public function index(): void
    {
        Auth::requireCanBook();
        if (!$this->requireSetup()) {
            return;
        }
        $isAdmin = Auth::isAdmin();
        $pg = pagination($this->helpdesk->countForUser(Auth::id(), $isAdmin), 20);
        view('helpdesk/index', [
            'title' => 'Helpdesk',
            'tickets' => $this->helpdesk->allForUser(Auth::id(), $isAdmin, $pg['perPage'], $pg['offset']),
            'isAdmin' => $isAdmin,
            'pagination' => $pg,
        ]);
    }

    public function create(): void
    {
        Auth::requireCanBook();
        if (!$this->requireSetup()) {
            return;
        }
        view('helpdesk/create', ['title' => 'Message the admin']);
    }

    public function store(): void
    {
        Auth::requireCanBook();
        if (!$this->requireSetup()) {
            return;
        }
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('helpdesk');
        }
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($subject === '' || $message === '') {
            flash('error', 'A subject and a message are both required.');
            redirect('helpdesk/create');
        }
        $id = $this->helpdesk->create(Auth::id(), mb_substr($subject, 0, 150), $message);
        $this->notif->notifyAdmins(
            'helpdesk_message',
            'New helpdesk message: "' . mb_substr($subject, 0, 100) . '"',
            mb_substr($message, 0, 200),
            'helpdesk/' . $id,
            null,
            [Auth::id()]
        );
        flash('success', 'Message sent — the admins have been notified.');
        redirect('helpdesk/' . $id);
    }

    public function show(int $id): void
    {
        Auth::requireCanBook();
        if (!$this->requireSetup()) {
            return;
        }
        $ticket = $this->ticketFor(Auth::id(), $id);
        if ($ticket === null) {
            flash('error', 'Ticket not found.');
            redirect('helpdesk');
        }
        view('helpdesk/show', [
            'title' => $ticket['subject'],
            'ticket' => $ticket,
            'replies' => $this->helpdesk->replies($id),
            'isAdmin' => Auth::isAdmin(),
        ]);
    }

    public function reply(int $id): void
    {
        Auth::requireCanBook();
        if (!$this->requireSetup()) {
            return;
        }
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('helpdesk');
        }
        $ticket = $this->ticketFor(Auth::id(), $id);
        if ($ticket === null) {
            flash('error', 'Ticket not found.');
            redirect('helpdesk');
        }
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($message === '') {
            flash('error', 'Write a reply first.');
            redirect('helpdesk/' . $id);
        }
        $this->helpdesk->reply($id, Auth::id(), $message);
        if (Auth::isAdmin()) {
            $this->notif->notify(
                (int) $ticket['user_id'],
                'helpdesk_reply',
                'Admin replied to "' . mb_substr($ticket['subject'], 0, 100) . '"',
                mb_substr($message, 0, 200),
                'helpdesk/' . $id
            );
        } else {
            $this->notif->notifyAdmins(
                'helpdesk_reply',
                Auth::user()['username'] . ' replied to "' . mb_substr($ticket['subject'], 0, 100) . '"',
                mb_substr($message, 0, 200),
                'helpdesk/' . $id,
                null,
                [Auth::id()]
            );
        }
        flash('success', 'Reply sent.');
        redirect('helpdesk/' . $id);
    }

    public function close(int $id): void
    {
        $this->setStatus($id, 'closed', 'Ticket closed.');
    }

    public function reopen(int $id): void
    {
        $this->setStatus($id, 'open', 'Ticket reopened.');
    }

    private function setStatus(int $id, string $status, string $done): void
    {
        Auth::requireCanBook();
        if (!$this->requireSetup()) {
            return;
        }
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('helpdesk');
        }
        $ticket = $this->ticketFor(Auth::id(), $id);
        if ($ticket === null) {
            flash('error', 'Ticket not found.');
            redirect('helpdesk');
        }
        $this->helpdesk->setStatus($id, $status);
        flash('success', $done);
        redirect('helpdesk/' . $id);
    }

    // The ticket, only if the signed-in user may see it: admins see
    // everything, anyone else only their own.
    private function ticketFor(int $userId, int $id): ?array
    {
        $ticket = $this->helpdesk->find($id);
        if ($ticket === null) {
            return null;
        }
        if (Auth::isAdmin() || (int) $ticket['user_id'] === $userId) {
            return $ticket;
        }
        return null;
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Services\NotificationService;

// The notifications inbox: a user's own notifications, newest first.
// Opening one marks it read and takes the user to whatever it is about.
final class NotificationController
{
    public function __construct(private NotificationService $notif) {}

    public function index(): void
    {
        Auth::requireLogin();
        view('notifications/index', [
            'title' => 'Notifications',
            'notifications' => $this->notif->forUser(Auth::id(), 50),
            'unread' => $this->notif->unreadCount(Auth::id()),
        ]);
    }

    public function read(int $id): void
    {
        Auth::requireLogin();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('notifications');
        }
        $n = $this->notif->findForUser(Auth::id(), $id);
        if ($n === null) {
            flash('error', 'Notification not found.');
            redirect('notifications');
        }
        $this->notif->markRead(Auth::id(), $id);
        if (!empty($n['link'])) {
            redirect($n['link']);
        }
        redirect('notifications');
    }

    public function readAll(): void
    {
        Auth::requireLogin();
        if (!is_post() || !verify_csrf()) {
            flash('error', 'Invalid request.');
            redirect('notifications');
        }
        $this->notif->markAllRead(Auth::id());
        flash('success', 'All notifications marked as read.');
        redirect('notifications');
    }
}

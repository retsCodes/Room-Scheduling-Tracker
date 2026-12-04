<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\User;


final class Auth
{
    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['user_id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function role(): ?string
    {
        return self::user()['role'] ?? null;
    }

    public static function isAdmin(): bool
    {
        return self::role() === 'admin';
    }

    // Admin view is on when the admin opened an admin page (or /admin) and
    // has not gone back to the user view (/ clears the flag). An admin on
    // the user view sees the same controls as a teacher: they can book,
    // but admin-only controls stay hidden until they switch to admin view.
    public static function isAdminMode(): bool
    {
        return self::isAdmin() && !empty($_SESSION['admin_mode']);
    }

    
    // Roles that can book rooms and manage schedules. The organizer picker
    // offers exactly these accounts.
    public const BOOKABLE_ROLES = ['admin', 'teacher', 'student_officer', 'student_mayor'];

    public static function canBook(): bool
    {
        return in_array(self::role(), self::BOOKABLE_ROLES, true);
    }

    
    public static function isReadOnly(): bool
    {
        return self::check() && !self::canBook();
    }

    
    public static function canManage(): bool
    {
        return self::isAdmin();
    }

    public static function login(array $userRow): void
    {
        session_regenerate_id(true);
        unset($userRow['password_hash']);
        $_SESSION['user'] = $userRow;
    }

    public static function logout(): void
    {
        unset($_SESSION['user']);
        session_regenerate_id(true);
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            flash('error', 'Please log in first.');
            redirect('login');
        }
    }

    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (!self::canManage()) {
            flash('error', 'Only an admin can do that.');
            redirect('');
        }
    }

    public static function requireCanBook(): void
    {
        self::requireLogin();
        if (!self::canBook()) {
            flash('error', 'Your role cannot book rooms.');
            redirect('');
        }
    }
}

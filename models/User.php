<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;


final class User
{
    public const ROLES = ['admin', 'teacher', 'student', 'student_officer', 'student_mayor'];

    public function __construct(private Database $db) {}

    public function find(int $id): ?array
    {
        return $this->db->one(
            'SELECT user_id, username, email, profile_img, role, section, org_name, phone_number
             FROM tblUsers WHERE user_id = ?',
            [$id]
        );
    }

    public function findByLogin(string $login): ?array
    {
        return $this->db->one(
            'SELECT * FROM tblUsers WHERE username = ? OR email = ? LIMIT 1',
            [$login, $login]
        );
    }

    public function findByUsername(string $username): ?array
    {
        return $this->db->one('SELECT * FROM tblUsers WHERE username = ? LIMIT 1', [$username]);
    }

    public function findByEmail(string $email): ?array
    {
        return $this->db->one('SELECT * FROM tblUsers WHERE email = ? LIMIT 1', [$email]);
    }

    
    public function all(array $filters = [], int $limit = 0, int $offset = 0): array
    {
        $params = [];
        $where = $this->filterWhere($filters, $params);
        $sql = 'SELECT user_id, username, email, profile_img, role, section, org_name, phone_number
             FROM tblUsers' . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY username';
        if ($limit > 0) {
            $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, (int) $offset);
        }
        return $this->db->all($sql, $params);
    }

    public function countAll(array $filters = []): int
    {
        $params = [];
        $where = $this->filterWhere($filters, $params);
        $row = $this->db->one(
            'SELECT COUNT(*) AS n FROM tblUsers' . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : ''),
            $params
        );
        return (int) ($row['n'] ?? 0);
    }

    // The WHERE behind the User List filters, shared by all() and
    // countAll() so the pager and the list never disagree.
    private function filterWhere(array $filters, array &$params): array
    {
        $where = [];
        if (!empty($filters['search'])) {
            $where[] = '(username LIKE ? OR email LIKE ?)';
            $params[] = '%' . $filters['search'] . '%';
            $params[] = '%' . $filters['search'] . '%';
        }
        if (!empty($filters['role']) && in_array($filters['role'], self::ROLES, true)) {
            $where[] = 'role = ?';
            $params[] = $filters['role'];
        }
        if (!empty($filters['section'])) {
            $where[] = 'section = ?';
            $params[] = $filters['section'];
        }
        if (!empty($filters['org_name'])) {
            $where[] = 'org_name = ?';
            $params[] = $filters['org_name'];
        }
        return $where;
    }

    // The values already in use, for the filter dropdowns.
    public function distinctSections(): array
    {
        $rows = $this->db->all("SELECT DISTINCT section FROM tblUsers WHERE section IS NOT NULL AND section <> '' ORDER BY section");
        return array_column($rows, 'section');
    }

    public function distinctOrgs(): array
    {
        $rows = $this->db->all("SELECT DISTINCT org_name FROM tblUsers WHERE org_name IS NOT NULL AND org_name <> '' ORDER BY org_name");
        return array_column($rows, 'org_name');
    }

    // Accounts that can book rooms and manage schedules, for the organizer
    // picker: admins, teachers, student officers and student mayors.
    public function bookable(): array
    {
        $roles = \App\Core\Auth::BOOKABLE_ROLES;
        $placeholders = implode(', ', array_fill(0, count($roles), '?'));
        return $this->db->all(
            'SELECT user_id, username, email, profile_img, role, section, org_name, phone_number
             FROM tblUsers WHERE role IN (' . $placeholders . ') ORDER BY username',
            $roles
        );
    }

    public function create(array $data): int
    {
        $this->db->run(
            'INSERT INTO tblUsers (username, email, password_hash, profile_img, role, section, org_name, phone_number)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['username'],
                $data['email'],
                password_hash($data['password'], PASSWORD_DEFAULT),
                $data['profile_img'] ?? null,
                $data['role'] ?? 'student',
                $data['section'] ?? null,
                $data['org_name'] ?? null,
                $data['phone_number'] ?? null,
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $this->db->run(
            'UPDATE tblUsers SET username = ?, email = ?, role = ?, section = ?, org_name = ?, phone_number = ?
             WHERE user_id = ?',
            [$data['username'], $data['email'], $data['role'], $data['section'] ?? null,
             $data['org_name'] ?? null, $data['phone_number'] ?? null, $id]
        );
    }

    public function updatePassword(int $id, string $password): void
    {
        $this->db->run(
            'UPDATE tblUsers SET password_hash = ? WHERE user_id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $id]
        );
    }

    
    public function updateProfile(int $id, array $data): void
    {
        $this->db->run(
            'UPDATE tblUsers SET username = ?, email = ?, section = ?, org_name = ?, phone_number = ?
             WHERE user_id = ?',
            [$data['username'], $data['email'], $data['section'] ?? null,
             $data['org_name'] ?? null, $data['phone_number'] ?? null, $id]
        );
    }

    public function updateProfileImg(int $id, ?string $path): void
    {
        $this->db->run('UPDATE tblUsers SET profile_img = ? WHERE user_id = ?', [$path, $id]);
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM tblUsers WHERE user_id = ?', [$id]);
    }

    public function verifyPassword(array $userRow, string $password): bool
    {
        return password_verify($password, $userRow['password_hash']);
    }
}

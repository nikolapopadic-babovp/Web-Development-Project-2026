<?php
require_once __DIR__ . '/BaseDao.php';

class UserDao extends BaseDao
{
    // Declare the table, key and fields that UserDao permits the shared CRUD methods to write.
    public function __construct(?PDO $pdo = null)
    {
        // The default SELECT hides password_hash so it is never returned by accident.
        parent::__construct(
            'users',
            'user_id',
            ['full_name', 'email', 'password_hash', 'role'],
            'user_id, full_name, email, role, created_at',
            $pdo
        );
    }

    // Lock the admin set in key order so concurrent demotions cannot both remove the last admin.
    public function lockAdminIds(): array
    {
        $rows = $this->query("SELECT user_id FROM users WHERE role = 'admin' ORDER BY user_id FOR UPDATE");
        return array_map('intval', array_column($rows, 'user_id'));
    }

    // Only the login service needs a hash for password_verify. Other reads omit it.
    public function getByEmailWithHash(string $email): ?array
    {
        return $this->queryOne('SELECT * FROM users WHERE email = :email', [':email' => $email]);
    }

    // SELECT 1 checks for a conflict without loading the account. UNIQUE handles concurrent inserts.
    public function emailExists(string $email): bool
    {
        return $this->queryOne('SELECT 1 AS found FROM users WHERE email = :email', [':email' => $email]) !== null;
    }

    // Return public account columns for the requested role.
    public function getByRole(string $role): array
    {
        return $this->query(
            'SELECT user_id, full_name, email, role, created_at FROM users WHERE role = :role ORDER BY full_name',
            [':role' => $role]
        );
    }
}

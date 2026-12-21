<?php
require_once __DIR__ . '/BaseDao.php';

class RunMemberDao extends BaseDao
{
    // Restrict the SQL result to the authenticated player before pagination.
    public function pageForUser(int $userId, int $limit, int $offset): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM run_members WHERE user_id = :uid ORDER BY run_member_id LIMIT :size OFFSET :skip'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':size', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':skip', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Declare the table, key and fields that RunMemberDao permits the shared CRUD methods to write.
    public function __construct(?PDO $pdo = null)
    {
        parent::__construct(
            'run_members',
            'run_member_id',
            ['run_id', 'user_id', 'membership_status'],
            '*',
            $pdo
        );
    }

    // Join the user table for names. The public game route exposes only the aggregate count.
    public function getByRun(int $runId): array
    {
        return $this->query(
            'SELECT rm.*, u.full_name
               FROM run_members rm
               JOIN users u ON u.user_id = rm.user_id
              WHERE rm.run_id = :run_id
              ORDER BY rm.joined_at',
            [':run_id' => $runId]
        );
    }

    // Select one user's related rows and join display data in a single query.
    public function getByUser(int $userId): array
    {
        return $this->query(
            'SELECT rm.*, r.title, r.starts_at
               FROM run_members rm
               JOIN runs r ON r.run_id = rm.run_id
              WHERE rm.user_id = :user_id
              ORDER BY r.starts_at',
            [':user_id' => $userId]
        );
    }

    // Match the two foreign keys of a unique relationship, independent of its surrogate ID.
    public function find(int $runId, int $userId): ?array
    {
        return $this->queryOne(
            'SELECT * FROM run_members WHERE run_id = :run_id AND user_id = :user_id',
            [':run_id' => $runId, ':user_id' => $userId]
        );
    }

    // Only joined memberships consume places. Waiting and cancelled rows do not.
    public function countJoined(int $runId): int
    {
        $row = $this->queryOne(
            "SELECT COUNT(*) AS total FROM run_members WHERE run_id = :run_id AND membership_status = 'joined'",
            [':run_id' => $runId]
        );
        return (int) $row['total'];
    }

    // Remove the single relationship without deleting the game or user.
    public function deleteByRunAndUser(int $runId, int $userId): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM run_members WHERE run_id = :run_id AND user_id = :user_id');
        $stmt->execute([':run_id' => $runId, ':user_id' => $userId]);
        return $stmt->rowCount();
    }
}

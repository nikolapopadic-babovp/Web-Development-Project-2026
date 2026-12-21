<?php
require_once __DIR__ . '/BaseDao.php';

class SavedCourtDao extends BaseDao
{
    // Declare the table, key and fields that SavedCourtDao permits the shared CRUD methods to write.
    public function __construct(?PDO $pdo = null)
    {
        parent::__construct(
            'saved_courts',
            'saved_court_id',
            ['user_id', 'court_id'],
            '*',
            $pdo
        );
    }

    // Restrict the SQL result to the authenticated player before pagination.
    public function pageForUser(int $id, int $limit, int $offset): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM saved_courts WHERE user_id = :id ORDER BY saved_court_id LIMIT :size OFFSET :skip'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':size', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':skip', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Select one user's related rows and join display data in a single query.
    public function getByUser(int $userId): array
    {
        return $this->query(
            'SELECT sc.saved_court_id, sc.created_at AS saved_at, c.*
               FROM saved_courts sc
               JOIN courts c ON c.court_id = sc.court_id
              WHERE sc.user_id = :user_id
              ORDER BY sc.created_at DESC',
            [':user_id' => $userId]
        );
    }

    // Match the two foreign keys of a unique relationship, independent of its surrogate ID.
    public function find(int $userId, int $courtId): ?array
    {
        return $this->queryOne(
            'SELECT * FROM saved_courts WHERE user_id = :user_id AND court_id = :court_id',
            [':user_id' => $userId, ':court_id' => $courtId]
        );
    }

    // Unsave one favourite while keeping the court available to everyone.
    public function deleteByUserAndCourt(int $userId, int $courtId): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM saved_courts WHERE user_id = :user_id AND court_id = :court_id');
        $stmt->execute([':user_id' => $userId, ':court_id' => $courtId]);
        return $stmt->rowCount();
    }
}

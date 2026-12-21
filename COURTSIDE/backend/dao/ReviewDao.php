<?php
require_once __DIR__ . '/BaseDao.php';

class ReviewDao extends BaseDao
{
    // Declare the table, key and fields that ReviewDao permits the shared CRUD methods to write.
    public function __construct(?PDO $pdo = null)
    {
        parent::__construct(
            'reviews',
            'review_id',
            ['user_id', 'court_id', 'rating', 'comment'],
            '*',
            $pdo
        );
    }

    // Retrieve records for one court using its foreign key.
    public function getByCourt(int $courtId): array
    {
        return $this->query(
            'SELECT rv.*, u.full_name
               FROM reviews rv
               JOIN users u ON u.user_id = rv.user_id
              WHERE rv.court_id = :court_id
              ORDER BY rv.created_at DESC',
            [':court_id' => $courtId]
        );
    }

    // Select one user's related rows and join display data in a single query.
    public function getByUser(int $userId): array
    {
        return $this->query(
            'SELECT rv.*, c.name AS court_name
               FROM reviews rv
               JOIN courts c ON c.court_id = rv.court_id
              WHERE rv.user_id = :user_id
              ORDER BY rv.created_at DESC',
            [':user_id' => $userId]
        );
    }

    // Match the two foreign keys of a unique relationship, independent of its surrogate ID.
    public function find(int $userId, int $courtId): ?array
    {
        return $this->queryOne(
            'SELECT * FROM reviews WHERE user_id = :user_id AND court_id = :court_id',
            [':user_id' => $userId, ':court_id' => $courtId]
        );
    }

    // COUNT gives review volume. AVG is null for an unrated court.
    public function getRatingSummary(int $courtId): array
    {
        $row = $this->queryOne(
            'SELECT COUNT(*) AS review_count, ROUND(AVG(rating), 1) AS average_rating FROM reviews WHERE court_id = :court_id',
            [':court_id' => $courtId]
        );
        return [
            'review_count'   => (int) $row['review_count'],
            'average_rating' => $row['average_rating'] === null ? null : (float) $row['average_rating'],
        ];
    }
}

<?php
require_once __DIR__ . '/BaseDao.php';

class RunDao extends BaseDao
{
    // SELECT FOR UPDATE makes competing changes to this game's capacity wait until commit.
    public function lockRun(int $id): ?array
    {
        return $this->queryOne('SELECT * FROM runs WHERE run_id = :id FOR UPDATE', [':id' => $id]);
    }

    // Declare the table, key and fields that RunDao permits the shared CRUD methods to write.
    public function __construct(?PDO $pdo = null)
    {
        parent::__construct(
            'runs',
            'run_id',
            ['court_id', 'creator_user_id', 'title', 'starts_at', 'max_players', 'skill_level', 'notes', 'status'],
            "runs.*, (SELECT COUNT(*) FROM run_members rm
                        WHERE rm.run_id = runs.run_id AND rm.membership_status = 'joined') AS joined_count",
            $pdo
        );
    }

    // Retrieve records for one court using its foreign key.
    public function getByCourt(int $courtId): array
    {
        return $this->query('SELECT * FROM runs WHERE court_id = :court_id ORDER BY starts_at', [':court_id' => $courtId]);
    }

    // A creator owns the run even if they have never joined it.
    public function getByCreator(int $userId): array
    {
        return $this->query('SELECT * FROM runs WHERE creator_user_id = :user_id ORDER BY starts_at', [':user_id' => $userId]);
    }

    // Filter by UTC start and actual attendance so a vacated spot becomes available again.
    public function getUpcoming(int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT r.*, c.name AS court_name, c.city AS court_city
               FROM runs r
               JOIN courts c ON c.court_id = r.court_id
              WHERE r.status IN ('open','full') AND r.starts_at > UTC_TIMESTAMP()
                AND (SELECT COUNT(*) FROM run_members m
                     WHERE m.run_id = r.run_id AND m.membership_status = 'joined') < r.max_players
              ORDER BY r.starts_at
              LIMIT :limit"
        );
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}

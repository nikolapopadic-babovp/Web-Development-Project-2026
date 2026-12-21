<?php
class RunService extends BaseService
{
    private CourtDao $courts;
    private UserDao $users;
    private RunMemberDao $members;

    // Compute Full from current attendance while preserving cancelled and completed states.
    private static function availability(array $row): array
    {
        $row['joined_count'] = (int) $row['joined_count'];
        if (in_array($row['status'], ['open', 'full'], true)) {
            $row['status'] = $row['joined_count'] >= (int) $row['max_players'] ? 'full' : 'open';
        }
        return $row;
    }

    // Return one ordered page. Stable ordering keeps successive offsets predictable on an unchanged dataset.
    public function getAll(int $limit = 50, int $offset = 0): array
    {
        return array_map(self::availability(...), parent::getAll($limit, $offset));
    }

    // Read one primary key. A missing DAO row becomes an HTTP 404 at the service boundary.
    public function getById(int $id): array
    {
        return self::availability(parent::getById($id));
    }

    // Lock the game before validating the new capacity against current attendance.
    public function update(int $id, array $data): array
    {
        return $this->dao->transaction(function () use ($id, $data): array {
            if (!$this->dao->lockRun($id)) throw new ServiceException('Run not found.', 404);
            return parent::update($id, $data);
        });
    }

    // Use injected dependencies in tests or construct the default DAOs for RunService.
    public function __construct(?RunDao $dao = null, ?CourtDao $courts = null, ?UserDao $users = null, ?RunMemberDao $members = null)
    {
        parent::__construct($dao ?? new RunDao());
        $this->courts = $courts ?? new CourtDao();
        $this->users = $users ?? new UserDao();
        $this->members = $members ?? new RunMemberDao();
    }

    // Convert accepted input to writable fields. Updates may omit fields that creation requires.
    protected function validate(array $data, bool $creating): array
    {
        Validation::fields($data,
            ['court_id', 'creator_user_id', 'title', 'starts_at', 'max_players', 'skill_level', 'notes', 'status'],
            $creating ? ['court_id', 'creator_user_id', 'title', 'starts_at', 'max_players'] : []);
        $clean = [];
        foreach (['court_id', 'creator_user_id'] as $name) {
            if (array_key_exists($name, $data)) $clean[$name] = Validation::id($data[$name], $name);
        }
        if (array_key_exists('title', $data)) $clean['title'] = Validation::text($data['title'], 'title', 150);
        if (array_key_exists('notes', $data)) $clean['notes'] = Validation::text($data['notes'], 'notes', 5000, true);
        if (array_key_exists('starts_at', $data)) $clean['starts_at'] = Validation::utcDate($data['starts_at']);
        if (array_key_exists('max_players', $data)) $clean['max_players'] = Validation::integer($data['max_players'], 'max_players', 2, 40);
        if (array_key_exists('skill_level', $data)) $clean['skill_level'] = Validation::oneOf($data['skill_level'], 'skill_level', ['beginner', 'intermediate', 'competitive', 'all']);
        if (array_key_exists('status', $data)) $clean['status'] = Validation::oneOf($data['status'], 'status', ['open', 'cancelled', 'completed']);
        return $clean;
    }

    // Check business constraints before insertion. The base class provides an optional hook.
    protected function beforeCreate(array $data): void
    {
        $this->checkReferences($data);
        if (($data['status'] ?? 'open') === 'open') $this->checkFuture($data['starts_at']);
    }

    // Use stored values alongside partial input to validate the effective change.
    protected function beforeUpdate(int $id, array $data, array $existing): void
    {
        $this->checkReferences($data);
        // A title-only edit of an old game must not silently reschedule it.
        $wasActive = in_array($existing['status'], ['open', 'full'], true);
        $active = in_array($data['status'] ?? $existing['status'], ['open', 'full'], true);
        // Reopening with no new date must still validate the previously stored time.
        $starts = $data['starts_at'] ?? $existing['starts_at'];
        if ($active && (!$wasActive || $starts !== $existing['starts_at'])) {
            $this->checkFuture($starts);
        }
        // A smaller capacity must accommodate every player who already holds a place.
        if (isset($data['max_players']) && $data['max_players'] < $this->members->countJoined($id)) {
            throw new ServiceException('max_players cannot be lower than the number of joined players.', 409);
        }
    }

    // Verify both referenced records so invalid IDs produce clear resource errors.
    private function checkReferences(array $data): void
    {
        if (isset($data['court_id']) && !$this->courts->getById($data['court_id'])) {
            throw new ServiceException('Court not found.', 404);
        }
        if (isset($data['creator_user_id']) && !$this->users->getById($data['creator_user_id'])) {
            throw new ServiceException('Creator user not found.', 404);
        }
    }

    // Compare normalized UTC timestamps to reject a newly scheduled or reopened past game.
    private function checkFuture(string $utc): void
    {
        if ($utc <= gmdate('Y-m-d H:i:s')) {
            throw new ServiceException('An open run must start in the future (UTC).');
        }
    }
}

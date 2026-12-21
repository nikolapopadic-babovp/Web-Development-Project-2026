<?php
class RunMemberService extends BaseService
{
    private RunDao $runs;
    private UserDao $users;

    // Scope the list at the data layer using the identity established by authentication.
    public function forPlayer(int $id, int $limit, int $offset): array
    {
        return $this->dao->pageForUser($id, $limit, $offset);
    }

    // All membership writes acquire the parent game lock before reading the number of available places.
    private function withRun(int $runId, callable $work): mixed
    {
        return $this->dao->transaction(function () use ($runId, $work) {
            // Competing joins for this game must finish before this request checks capacity.
            if (!$this->runs->lockRun($runId)) throw new ServiceException('Run not found.', 404);
            return $work();
        });
    }

    // Validate the parent ID before acquiring its lock. The duplicate and capacity checks run inside it.
    public function create(array $data): array
    {
        $runId = Validation::id($data['run_id'] ?? null, 'run_id');
        return $this->withRun($runId, fn() => parent::create($data));
    }

    // The run ID is immutable, so the existing relationship identifies the correct parent lock.
    public function update(int $id, array $data): array
    {
        $runId = (int) $this->getById($id)['run_id'];
        return $this->withRun($runId, fn() => parent::update($id, $data));
    }

    // Serialize leaving with joining to keep the available-place calculation consistent.
    public function delete(int $id): void
    {
        $runId = (int) $this->getById($id)['run_id'];
        $this->withRun($runId, function () use ($id): void { parent::delete($id); });
    }

    // Use injected dependencies in tests or construct the default DAOs for RunMemberService.
    public function __construct(?RunMemberDao $dao = null, ?RunDao $runs = null, ?UserDao $users = null)
    {
        parent::__construct($dao ?? new RunMemberDao());
        $this->runs = $runs ?? new RunDao();
        $this->users = $users ?? new UserDao();
    }

    // Convert accepted input to writable fields. Updates may omit fields that creation requires.
    protected function validate(array $data, bool $creating): array
    {
        Validation::fields($data, $creating ? ['run_id', 'user_id', 'membership_status'] : ['membership_status'],
            $creating ? ['run_id', 'user_id'] : []);
        $clean = [];
        foreach (['run_id', 'user_id'] as $field) {
            if (array_key_exists($field, $data)) $clean[$field] = Validation::id($data[$field], $field);
        }
        if (array_key_exists('membership_status', $data)) {
            $clean['membership_status'] = Validation::oneOf($data['membership_status'], 'membership_status', ['joined', 'waitlisted', 'cancelled']);
        }
        return $clean;
    }

    // Check business constraints before insertion. The base class provides an optional hook.
    protected function beforeCreate(array $data): void
    {
        if (!$this->users->getById($data['user_id'])) throw new ServiceException('User not found.', 404);
        // A waitlisted player already has a row. They must update it instead of creating a duplicate.
        if ($this->dao->find($data['run_id'], $data['user_id'])) {
            throw new ServiceException('User already has a membership in this run.', 409);
        }
        $this->validateEntry($data['run_id'], $data['membership_status'] ?? 'joined');
    }

    // Use stored values alongside partial input to validate the effective change.
    protected function beforeUpdate(int $id, array $data, array $existing): void
    {
        if (($data['membership_status'] ?? '') !== 'cancelled' &&
            ($data['membership_status'] ?? '') !== $existing['membership_status']) {
            $this->validateEntry((int) $existing['run_id'], $data['membership_status']);
        }
    }

    // A cancelled membership takes no place. Active entries require an upcoming game and joins need capacity.
    private function validateEntry(int $runId, string $status): void
    {
        $run = $this->runs->getById($runId);
        if (!$run) throw new ServiceException('Run not found.', 404);
        if ($status === 'cancelled') return;
        if (!in_array($run['status'], ['open', 'full'], true) || $run['starts_at'] <= gmdate('Y-m-d H:i:s')) {
            throw new ServiceException('Only upcoming active runs accept players.', 409);
        }
        // Count confirmed attendance while still holding the parent lock.
        if ($status === 'joined' && $this->dao->countJoined($runId) >= (int) $run['max_players']) {
            throw new ServiceException('Run is full. Choose waitlisted instead.', 409);
        }
    }
}

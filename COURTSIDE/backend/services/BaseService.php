<?php
/** Base service: shared CRUD flow; child services supply entity validation and rules. */
abstract class BaseService
{
    protected BaseDao $dao;

    // Inject the DAO once so all shared CRUD methods use the same repository.
    public function __construct(BaseDao $dao)
    {
        $this->dao = $dao;
    }

    // Return one ordered page. Stable ordering keeps successive offsets predictable on an unchanged dataset.
    public function getAll(int $limit = 50, int $offset = 0): array
    {
        return $this->dao->getAll($limit, $offset);
    }

    // Read one primary key. A missing DAO row becomes an HTTP 404 at the service boundary.
    public function getById(int $id): array
    {
        $row = $this->dao->getById($id);
        if ($row === null) {
            throw new ServiceException('Resource not found.', 404);
        }
        return $row;
    }

    // Validate and check relationships before writing, then reload the database-generated representation.
    public function create(array $data): array
    {
        $clean = $this->validate($data, true);
        $this->beforeCreate($clean);
        $id = $this->dao->insert($clean);
        return $this->getById($id);
    }

    // Load the existing row, validate partial input, apply domain rules and return the refreshed record.
    public function update(int $id, array $data): array
    {
        $existing = $this->getById($id);
        $clean = $this->validate($data, false);
        $this->beforeUpdate($id, $clean, $existing);
        $this->dao->update($id, $clean);
        return $this->getById($id);
    }

    // Resolve the record first so a missing key produces 404 even when DELETE would affect zero rows.
    public function delete(int $id): void
    {
        $this->getById($id);
        $this->dao->delete($id);
    }

    // Convert accepted input to writable fields. Updates may omit fields that creation requires.
    abstract protected function validate(array $data, bool $creating): array;

    // Check business constraints before insertion. The base class provides an optional hook.
    protected function beforeCreate(array $data): void {}
    // Use stored values alongside partial input to validate the effective change.
    protected function beforeUpdate(int $id, array $data, array $existing): void {}
}

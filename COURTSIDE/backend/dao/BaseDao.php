<?php
require_once __DIR__ . '/Database.php';

/**
 * Reusable CRUD methods for every table.
 * Child classes only say which table, primary key and columns they own.
 *
 * Values are always sent through PDO prepared statements. Table and column names
 * cannot be bound, so they are never taken from user input: column names in
 * insert()/update() are filtered through the $columns whitelist of the child class.
 */
abstract class BaseDao
{
    protected PDO $pdo;
    protected string $table;
    protected string $primaryKey;
    /** @var string[] columns that may be written by insert()/update() */
    protected array $columns;
    /** columns returned by SELECT (a child can hide e.g. password_hash) */
    protected string $selectColumns;

    // A nested operation joins its caller's transaction. Only the owner may commit or roll back.
    public function transaction(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) return $work();
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            // Publish the changes only after the entire callback completes.
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            // Undo partial writes and rethrow the original exception for HTTP error mapping.
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    // Each child supplies fixed table metadata, a write whitelist and a safe SELECT projection.
    public function __construct(string $table, string $primaryKey, array $columns, string $selectColumns = '*', ?PDO $pdo = null)
    {
        $this->table         = $table;
        $this->primaryKey    = $primaryKey;
        $this->columns       = $columns;
        $this->selectColumns = $selectColumns;
        $this->pdo           = $pdo ?? Database::connect();
    }

    // Return one ordered page. Stable ordering keeps successive offsets predictable on an unchanged dataset.
    public function getAll(int $limit = 100, int $offset = 0): array
    {
        $sql  = "SELECT {$this->selectColumns} FROM `{$this->table}` ORDER BY `{$this->primaryKey}` LIMIT :limit OFFSET :offset";
        $stmt = $this->pdo->prepare($sql);
        // Bind page sizes as integers because SQL LIMIT takes a number.
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Read one primary key. A missing DAO row becomes an HTTP 404 at the service boundary.
    public function getById(int $id): ?array
    {
        $sql  = "SELECT {$this->selectColumns} FROM `{$this->table}` WHERE `{$this->primaryKey}` = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    // Bind each value separately and return the generated key so the service can reload defaults.
    public function insert(array $data): int
    {
        $data = $this->onlyAllowedColumns($data);
        if ($data === []) {
            throw new InvalidArgumentException('No valid columns to insert.');
        }

        $names        = array_keys($data);
        $columnList   = '`' . implode('`, `', $names) . '`';
        $placeholders = ':' . implode(', :', $names);

        $stmt = $this->pdo->prepare("INSERT INTO `{$this->table}` ($columnList) VALUES ($placeholders)");
        $stmt->execute($data);
        return (int) $this->pdo->lastInsertId();
    }

    // Apply only submitted writable fields. The primary key identifies the row and cannot be rewritten.
    public function update(int $id, array $data): int
    {
        $data = $this->onlyAllowedColumns($data);
        if ($data === []) {
            throw new InvalidArgumentException('No valid columns to update.');
        }

        // Build the SET list from approved fields. The separate primary key chooses the target row.
        $assignments = [];
        foreach (array_keys($data) as $name) {
            $assignments[] = "`$name` = :$name";
        }

        $stmt = $this->pdo->prepare(
            "UPDATE `{$this->table}` SET " . implode(', ', $assignments) . " WHERE `{$this->primaryKey}` = :pk_id"
        );
        $stmt->execute($data + [':pk_id' => $id]);
        return $stmt->rowCount();
    }

    // Delete by primary key. Database foreign keys decide which related rows cascade or block deletion.
    public function delete(int $id): int
    {
        $stmt = $this->pdo->prepare("DELETE FROM `{$this->table}` WHERE `{$this->primaryKey}` = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount();
    }

    // Fetch a list for a fixed SQL statement with separately bound values.
    protected function query(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Return null for no match so callers can distinguish absence from a database failure.
    protected function queryOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    // Only trusted column names may become SQL identifiers. Placeholders protect values only.
    private function onlyAllowedColumns(array $data): array
    {
        return array_intersect_key($data, array_flip($this->columns));
    }
}

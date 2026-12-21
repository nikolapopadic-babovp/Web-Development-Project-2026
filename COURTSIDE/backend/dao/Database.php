<?php
/**
 * Creates the single PDO connection used by all DAO classes.
 * Credentials come from backend/config/config.php (not committed to Git).
 */
class Database
{
    private static ?PDO $connection = null;

    // Reuse one PDO handle per request so all participating DAOs share locks and rollback.
    public static function connect(): PDO
    {
        // Sharing this handle is essential for service transactions involving several DAOs.
        if (self::$connection !== null) {
            return self::$connection;
        }

        $configFile = __DIR__ . '/../config/config.php';
        if (!is_file($configFile)) {
            throw new RuntimeException('Missing backend/config/config.php. Copy config.example.php and fill in your values.');
        }
        $db = (require $configFile)['db'];

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'], $db['port'], $db['name'], $db['charset']
        );

        try {
            self::$connection = new PDO($dsn, $db['user'], $db['pass'], [
                // Exceptions let the transaction owner roll back failed writes.
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // errors become exceptions
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // rows as associative arrays
                // Use native prepares. Bind each repeated value with its own placeholder.
                PDO::ATTR_EMULATE_PREPARES   => false,                    // real prepared statements
                // An unchanged matching row is still a successful update.
                PDO::MYSQL_ATTR_FOUND_ROWS   => true,                     // rowCount() = matched rows, not only changed rows
            ]);
        } catch (PDOException $e) {
            // Do not chain $e: it could expose host/user details to callers.
            throw new PDOException('Database connection failed.');
        }

        // Use UTC for database-generated timestamps regardless of the server's local time.
        self::$connection->prepare("SET time_zone = '+00:00'")->execute();
        return self::$connection;
    }
}

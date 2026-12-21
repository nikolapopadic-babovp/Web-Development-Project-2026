<?php
/** HTTP formatting belongs to the presentation layer, never to DAOs/services. */
final class ApiResponder
{
    // Execute a service callback and route exceptions through the same HTTP response policy.
    public static function handle(callable $action, int $successCode = 200, string $message = 'OK'): void
    {
        try {
            self::send($action(), $successCode, $message);
        } catch (Throwable $error) {
            self::error($error);
        }
    }

    // Keep the same data and message envelope for successful and failed API calls.
    public static function send(mixed $data, int $status = 200, string $message = 'OK'): void
    {
        Flight::json(['data' => $data, 'message' => $message], $status);
    }

    // Map expected exceptions to safe public messages. Never serialize the original database exception.
    public static function error(Throwable $error): void
    {
        RequestLog::$event .= ' ' . get_class($error);
        if ($error instanceof ServiceException) {
            self::send(null, $error->status(), $error->getMessage());
            return;
        }
        if ($error instanceof PDOException) {
            // MySQL constraint violations: duplicate, cannot delete referenced row, invalid FK.
            $code = (int) ($error->errorInfo[1] ?? 0);
            // Duplicate unique keys mean a conflict, including races after a successful pre-check.
            if ($code === 1062) {
                self::send(null, 409, 'This record already exists.');
                return;
            }
            // A foreign key may block deletion of a parent or insertion of an invalid child.
            if ($code === 1451 || $code === 1452) {
                self::send(null, 409, 'The operation conflicts with a related record.');
                return;
            }
        }
        // Do not leak exception messages, database credentials, SQL, or file paths.

        self::send(null, 500, 'An internal server error occurred.');
    }

    // Check the top-level JSON shape before converting an object to an associative PHP array.
    public static function body(): array
    {
        $raw = Flight::request()->getBody();
        if ($raw === '' || trim($raw) === '') throw new ServiceException('JSON request body is required.');
        try {
            // Require an object, not a scalar or JSON array.
            // First distinguish an object from an array. Associative decoding alone collapses {} and [].
            $object = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new ServiceException('Malformed JSON request body.');
        }
        if (!is_object($object)) throw new ServiceException('JSON request body must be an object.');
        return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    }
}

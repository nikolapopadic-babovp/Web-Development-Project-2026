<?php
/** Flight route middleware. Throwing preserves JSON 401/403 through the global handler. */
final class Access
{
    // Optional routes allow anonymous requests. Supplied credentials must still be valid.
    public static function authenticate(bool $optional = false): Closure
    {
        return static function () use ($optional): void {
            // Apache rewrites may forward the bearer header under either server variable.
            $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
            if ($optional && $header === '') return;
            if (!preg_match('/^Bearer ([A-Za-z0-9_.-]{1,4096})$/iD', $header, $match)) {
                throw new ServiceException('Please log in.', 401);
            }
            // Verify token integrity and expiration before trusting its subject as a user ID.
            $id = TokenService::verify($match[1]);
            try {
                // Reload the account on each request so role changes take effect without a new JWT.
                RequestLog::$actor = (new UserService())->getById($id);
            } catch (ServiceException $error) {
                // A deleted account invalidates its session. Preserve unrelated server errors.
                if ($error->status() !== 404) throw $error;
                throw new ServiceException('Account unavailable.', 401);
            }
        };
    }

    // Attribute documentation and routing errors where possible without changing their response.
    public static function identifyForLog(): void
    {
        if (RequestLog::$actor !== null) return;
        try {
            (self::authenticate(true))();
        } catch (Throwable $error) {
            RequestLog::$event .= ' unverified credentials';
        }
    }

    // Return a reusable Flight closure that rejects a signed-in user outside the allowed roles with 403.
    public static function roles(string ...$allowed): Closure
    {
        // The closure captures its allowed roles when Flight registers the route.
        return static function () use ($allowed): void {
            if (!in_array(RequestLog::$actor['role'] ?? 'guest', $allowed, true)) {
                throw new ServiceException('You do not have permission for this action.', 403);
            }
        };
    }

    // A player ID limits access to owned rows. The route middleware must first reject guests on private routes.
    public static function playerId(): ?int
    {
        return (RequestLog::$actor['role'] ?? '') === 'player' ? (int) RequestLog::$actor['user_id'] : null;
    }

    // Compare the stored owner with the authenticated ID before permitting a protected operation.
    public static function owner(string $entity, array $row): void
    {
        // Game ownership uses creator_user_id. Other player-owned rows use user_id.
        $field = $entity === 'runs' ? 'creator_user_id' : 'user_id';
        if (self::playerId() !== null && (int) ($row[$field] ?? 0) !== self::playerId()) {
            throw new ServiceException('You can only manage your own records.', 403);
        }
    }

    // Assign the current player on creation and reject attempts to write on behalf of another player.
    public static function input(string $entity, bool $create): array
    {
        $body = ApiResponder::body();
        // Game ownership uses creator_user_id. Other player-owned rows use user_id.
        $field = $entity === 'runs' ? 'creator_user_id' : 'user_id';
        if (self::playerId() !== null && ($create || array_key_exists($field, $body))) {
            if (array_key_exists($field, $body) && Validation::id($body[$field], $field) !== self::playerId()) {
                throw new ServiceException('You cannot assign another player.', 403);
            }
            if ($create) $body[$field] = self::playerId();
        }
        return $body;
    }
}

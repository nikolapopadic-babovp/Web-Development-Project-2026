<?php
// Public signup accepts no role field. UserService defaults the new account to player.
Flight::route('POST /api/auth/register', static function (): void {
    RequestLog::$event = 'registration failed';
    $input = ApiResponder::body();
    Validation::fields($input, ['full_name', 'email', 'password'], ['full_name', 'email', 'password']);
    RequestLog::$actor = (new UserService())->create($input);
    RequestLog::$event = 'registration succeeded';
    ApiResponder::send(RequestLog::$actor, 201, 'Account created.');
});

// An unsuccessful login stays marked as failed until verification and token creation succeed.
Flight::route('POST /api/auth/login', static function (): void {
    RequestLog::$event = 'login failed';
    $input = ApiResponder::body();
    Validation::fields($input, ['email', 'password'], ['email', 'password']);
    $user = (new UserService())->login($input);
    $token = TokenService::issue((int) $user['user_id']);
    RequestLog::$actor = $user;
    RequestLog::$event = 'login succeeded';
    ApiResponder::send(['token' => $token, 'user' => $user]);
});

// The middleware already resolved the current account, so this route needs no second query.
Flight::route('GET /api/auth/me', static function (): void {
    ApiResponder::send(RequestLog::$actor);
})->addMiddleware(Access::authenticate());

// Register the same collection and item operations for each trusted entity and service pair.
function registerCrudRoutes(string $entity, string $class): void
{
    $path = '/api/' . $entity;
    // Guests may browse the directory, games and reviews. Other lists require authentication.
    $public = in_array($entity, ['courts', 'runs', 'reviews'], true);
    $read = [Access::authenticate($public)];
    if (!$public) $read[] = $entity === 'users' ? Access::roles('admin') : Access::roles('admin', 'player');
    // Only administrators may manage accounts and courts. Other writes also require ownership checks for players.
    $write = [Access::authenticate(), in_array($entity, ['users', 'courts'], true)
        ? Access::roles('admin') : Access::roles('admin', 'player')];

    // Collection GET applies pagination and picks the relevant search or visibility rule.
    Flight::route("GET $path", static function () use ($class): void {
        $service = new $class();
        $query = Flight::request()->query->getData();
        [$limit, $offset] = Validation::pagination($query);
        if ($service instanceof CourtService) {
            $rows = $service->search($query, $limit, $offset);
        // A player's private lists must be scoped on the server even if the browser omits filters.
        } elseif (($service instanceof SavedCourtService || $service instanceof RunMemberService) && Access::playerId() !== null) {
            $rows = $service->forPlayer(Access::playerId(), $limit, $offset);
        } else {
            $rows = $service->getAll($limit, $offset);
        }
        ApiResponder::send($rows);
    })->addMiddleware($read);

    // The route parameter comes from the URL. Validate it before loading one record.
    Flight::route("GET $path/@id", static function ($id) use ($class, $entity): void {
        $row = (new $class())->getById(Validation::id($id));
        if (in_array($entity, ['saved-courts', 'run-members'], true)) Access::owner($entity, $row);
        ApiResponder::send($row);
    })->addMiddleware($read);

    // A successful creation returns 201 with the new row, including its generated ID.
    Flight::route("POST $path", static function () use ($class, $entity): void {
        ApiResponder::send((new $class())->create(Access::input($entity, true)), 201, 'Created.');
    })->addMiddleware($write);

    // Both update verbs accept partial fields here. DELETE needs the ID only.
    foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
        Flight::route("$method $path/@id", static function ($id) use ($class, $entity, $method): void {
            $service = new $class();
            $id = Validation::id($id);
            // Check the original database owner before applying any requested changes.
            Access::owner($entity, $service->getById($id));
            if ($method === 'DELETE') {
                $service->delete($id);
                ApiResponder::send(null, 200, 'Deleted.');
            } else {
                ApiResponder::send($service->update($id, Access::input($entity, false)), 200, 'Updated.');
            }
        })->addMiddleware($write);
    }
}

// These six explicit mappings prevent clients from choosing arbitrary classes or tables.
registerCrudRoutes('users', UserService::class);
registerCrudRoutes('courts', CourtService::class);
registerCrudRoutes('runs', RunService::class);
registerCrudRoutes('run-members', RunMemberService::class);
registerCrudRoutes('saved-courts', SavedCourtService::class);
registerCrudRoutes('reviews', ReviewService::class);

// The API root identifies the running application without exposing configuration.
Flight::route('GET /api', static function (): void {
    Access::identifyForLog();
    ApiResponder::send(['name' => 'COURTSIDE API', 'milestone' => '4']);
});

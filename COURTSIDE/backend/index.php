<?php
/** Single public FlightPHP entrypoint, for http://localhost/.../backend/api/courts */
// Composer maps class names to PHP files. Without vendor, Flight cannot register any routes.
$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['data' => null, 'message' => 'Backend dependencies missing. Run composer install inside backend/.']);
    exit;
}
require_once $autoload;

ini_set('display_errors', '0');
// Register logging before routing so even rejected requests get an entry.
Flight::before('start', static function (): void { RequestLog::begin(); });
Flight::set('flight.debug', false);
// A known route with the wrong HTTP verb is 405. An unknown URL is 404.
Flight::map('methodNotFound', static function (): void {
    Access::identifyForLog();
    ApiResponder::send(null, 405, 'Method not allowed.');
});
// Keep authorization aligned with the HTTP method actually sent by the client.
Flight::set('flight.allow_method_override', false);
Flight::map('notFound', static function (): void {
    Access::identifyForLog();
    ApiResponder::send(null, 404, 'Route not found.');
});
// Route unexpected exceptions through the shared JSON formatter.
Flight::map('error', static function (Throwable $error): void {
    ApiResponder::error($error);
});

require_once __DIR__ . '/routes/api.php';
// Allow guest venue searches while checking any bearer token the browser supplies.
Flight::group('', static function (): void {
    require_once __DIR__ . '/routes/external.php';
}, [Access::authenticate(true)]);
require_once __DIR__ . '/routes/docs.php';

// Remember the previous buffer depth so error handling can discard partial output.
$level = ob_get_level();
try {
    // Dispatch the matched route through its middleware chain.
    Flight::start();
} catch (Throwable $error) {
    while (ob_get_level() > $level) ob_end_clean();
    Flight::response()->clear();
    Flight::error($error);
    Flight::stop();
}

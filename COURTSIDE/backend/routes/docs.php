<?php
/** Public documentation pages. Swagger UI consumes the exact OpenAPI JSON served here. */
// Serve the specification directly because Swagger expects an OpenAPI document without the API envelope.
Flight::route('GET /api/openapi.json', static function (): void {
    Access::identifyForLog();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    readfile(__DIR__ . '/../openapi.json');
});
// The visual documentation is a static HTML shell that requests the adjacent JSON specification.
Flight::route('GET /api/docs', static function (): void {
    Access::identifyForLog();
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    readfile(__DIR__ . '/../swagger/index.html');
});

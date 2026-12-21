# COURTSIDE — Milestone 4

COURTSIDE is a responsive single-page application for finding basketball courts, saving favourites, and planning and joining pickup games. The backend is a **FlightPHP REST API** with PHP services, PDO DAOs and a MySQL database. Six database entities have full CRUD endpoints, documented with OpenAPI/Swagger. A **sports-venue discovery** feature (external API) is visible on the *Find courts* screen.

## Milestone 4

Guests can browse courts, reviews, games and external discovery. New registrations always create players. Players can organise games, join or leave, save courts and review them. The profile uses the current account and its activity. Admins can manage all six tables under Administration.

The API accepts a Bearer JWT in the Authorization header. Log in through POST /api/auth/login and use data.token in Swagger's Authorize dialog. GET /api/auth/me resolves the account and role from the database. Tokens expire in one hour. Logout clears the current tab's session storage. A previously copied token remains valid until expiry unless the account disappears or the signing key changes.

Request and authentication events go to backend/logs/info.log. Failed requests, rejected access, login failures and exceptions go to backend/logs/error.log. Provider events share these files. The logs directory must be writable by PHP. Never commit logs.

## Stack
- Backend: PHP 8.1+, FlightPHP 3, firebase/php-jwt, Composer, PDO, MySQL/MariaDB.
- Frontend: HTML view fragments, JavaScript, jQuery, Bootstrap 5, CSS, hash-based SPA router.
- External API: [MapLark OSM Features v3](https://maplark.com/developer) (needs an API key). If MapLark is unavailable the backend automatically falls back to the public OpenStreetMap services **Photon** and then **Overpass** (no key). Searches by venue name or neighbourhood use Photon directly.
- Documentation: OpenAPI 3.0.3 + Swagger UI (loaded from the jsDelivr CDN, so the browser needs internet).

## Folder structure
```text
COURTSIDE/
  frontend/      # SPA: css, js, views, assets
  backend/
    index.php    # single FlightPHP entry point
    routes/      # api.php (CRUD), external.php, docs.php, ApiResponder.php
    services/    # six entity services, Validation, external API services, ExternalApiLog
    middleware/  # authentication, role and ownership checks, request logging
    dao/         # PDO DAOs (BaseDao + one per entity)
    config/      # config.example.php (config.php is git-ignored)
    swagger/     # Swagger UI page
    openapi.json # OpenAPI specification
    tests/       # DAO, M4 regression and mocked external-API tests
    logs/        # info.log / error.log (git-ignored)
  database/      # courtside.sql, ERD source
  docs/          # DATABASE.md, ERD.md, erd.svg, AI_LOG.md
  AGENTS.md
```

The application source lives in the COURTSIDE/ subfolder of this repository. All relative application paths below refer to that subfolder.

## Run locally (XAMPP)
1. Start Apache and MySQL in XAMPP.
2. **Fresh installation only.** Import `database/courtside.sql` in phpMyAdmin. **This drops and recreates the `courtside` database.**
3. Preserve existing private settings. For a fresh installation copy `backend/config/config.example.php` to `backend/config/config.php` and fill in your MySQL values and, optionally, `maplark_api_key`. Generate a signing key once with `php -r "echo bin2hex(random_bytes(32));"` and paste the result as the string value of `jwt_secret`. Never commit `config.php`.
4. In `backend/` run `composer install`, then `composer dump-autoload -o`.
5. Frontend: <http://localhost/Courtside/COURTSIDE/frontend/#/courts>
6. API base: <http://localhost/Courtside/COURTSIDE/backend/api>
7. Swagger UI: <http://localhost/Courtside/COURTSIDE/backend/api/docs>
8. OpenAPI JSON: <http://localhost/Courtside/COURTSIDE/backend/api/openapi.json>
9. External API example: <http://localhost/Courtside/COURTSIDE/backend/api/external/sports-halls?lat=43.8563&lon=18.4131&radius=5000&limit=20>


## Entities and relationships
- `users` — accounts with the roles `player` and `admin`.
- `courts` — courts and locations; optional external source and ID.
- `runs` — scheduled pickup games; belong to one court and one creator (user).
- `run_members` — users taking part in runs (user ↔ run).
- `saved_courts` — favourite courts (user ↔ court).
- `reviews` — one rating per user per court.

See [`docs/DATABASE.md`](COURTSIDE/docs/DATABASE.md), [`docs/ERD.md`](COURTSIDE/docs/ERD.md) and [`database/courtside.sql`](COURTSIDE/database/courtside.sql).

## Roles and test accounts
| Role | Local seed email |
|---|---|
| admin | admin@courtside.test |
| player | player@courtside.test |

The seed passwords are in the existing comments immediately before INSERT INTO users in database/courtside.sql. Use these only on a local test database. Change seeded credentials before any deployment.

## External API
- **Providers:** MapLark first, then Photon, then Overpass (all OpenStreetMap data).
- **Feature:** *Find courts → Find basketball courts and sports halls* shows nearby basketball courts and indoor sports halls as cards with an OpenStreetMap link. Venues can be searched by name or neighbourhood.
- **Endpoints:** `GET /api/external/sports-halls` (`lat`, `lon`, `radius`, `limit`, optional `name`, `area`) and `GET /api/external/courts`. Both are documented in Swagger.
- **Safety:** the browser never sees the API key; requests have timeouts; failures are written to `backend/logs/error.log` and shown as a friendly message. The rest of the application keeps working when the external API is down.
- Results are not imported into the local database and do not guarantee that a venue is open to the public.
- Attribution: © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright).

## Game and account rules
- Full is derived from the number of joined players, not manually set. A player may waitlist without consuming a place; promotion is manual when a place becomes available.
- Players see only their own memberships and favourites; public game data contains an aggregate joined count.
- The last administrator cannot be deleted or demoted. Admins must first promote another account.
- Datetimes are stored in UTC. Existing historical games may be edited without changing their start time; reopening requires a future start.
- Keep Apache rewriting enabled and allow the included .htaccess files. Do not serve database dumps, documentation, logs, tests or configuration to the browser.


## Documentation and deployment
- `AGENTS.md` — rules for AI coding assistants; `docs/AI_LOG.md` — AI usage per milestone.
- Deployed application: *added in Milestone 5*.

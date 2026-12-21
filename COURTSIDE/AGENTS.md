# COURTSIDE repository instructions

## Project

Milestone 4 covers live CRUD, authentication, authorization and logging. Paths below are relative to COURTSIDE/, the application folder inside the repository.
COURTSIDE is a responsive single-page web application for discovering basketball courts, saving favourites, and organising or joining pickup games. It is designed for local basketball players and a platform administrator.

**Roles:** player, admin. **Entities (implemented in this milestone):** users, courts, runs, run_members, saved_courts, reviews (six entities). Schema: `database/courtside.sql`, described in `docs/DATABASE.md`.

## Technology stack
- Frontend: HTML templates, CSS, JavaScript, jQuery, Bootstrap 5; single-page application (SPA).
- Backend: PHP 8.1+ with FlightPHP REST API (services, routes, OpenAPI, firebase/php-jwt and Flight middleware), PDO, MySQL / MariaDB.
- Local environment: XAMPP / Apache and MySQL.
- External API: MapLark OSM Features v3 API for live sports venue discovery (sports halls, sports centres and arenas) via backend. API credentials must remain server-side; do not call a secret-bearing API directly from the static frontend.

## Folder structure
- `frontend/css/`, `frontend/js/`, `frontend/views/`, `frontend/assets/`
- `backend/routes/`, `services/`, `dao/`, `middleware/`, `config/`, `logs/`
- `.github/agents/`: Frontend, Backend, Reviewer custom agents
- `.agents/skills/update-ai-log/SKILL.md`
- `docs/`: AI log, draft ERD and project notes
- `backend/dao/`: `Database.php` (PDO connection), `BaseDao.php` (reusable CRUD) and one `<Entity>Dao.php` per table
- `database/`: `courtside.sql` (schema + sample data) and the ERD source


## Frontend rules
- Each view is a separate HTML fragment in `frontend/views/`; `frontend/index.html` is the SPA shell.
- Navigation must change views without a full page reload (hash routing).
- Use Bootstrap 5 classes and shared CSS; avoid inline styles and duplicated layout markup.
- Load real entity data through frontend/js/api.js. Label seeded courts as samples. Do not imply that a sample court is live-verified.
- Use accessible labels, semantic elements, keyboard-operable controls and responsive layouts.
- Do not add libraries or frameworks without asking first.

## Backend rules
- Requests follow `route -> middleware -> service -> DAO -> database` as applicable.
- Only services call DAO classes. Routes never call DAO classes directly.
- All SQL uses PDO prepared statements.
- Routes return JSON with appropriate HTTP status codes and a consistent shape: `{ "data": ..., "message": "..." }`.
- Preserve Flight middleware for JWT, current roles, ownership, logging and safe JSON errors. Public registration creates only players. Users and court writes are admin-only.
- Limit player membership and favourite reads to their own rows. Expose joined_count on games without sending other players’ memberships.
- Lock the parent run before counting places and writing a membership or changing capacity. Derive full from joined_count. Check the effective date on reopening.
- Serialize admin removals and demotions. Keep at least one administrator. Never log credentials or Authorization headers.
- Never expose stack traces, SQL statements, filesystem paths or secrets in API responses.
- Every DAO extends `BaseDao`; each DAO declares its table, primary key and writable-column whitelist.
- DAOs contain only data access (SQL). No validation, business rules, HTTP code or password hashing in DAOs.
- Table and column names are never built from user input; only values are bound as parameters.
- `UserDao` never returns `password_hash` except in `getByEmailWithHash()` (used by login).
- Database credentials are read only through `Database::connect()` from ignored `backend/config/config.php`.

## Conventions
- PHP classes: PascalCase (`CourtService`, `CourtDao`); class filenames match class names.
- JavaScript and PHP variables/functions: camelCase.
- Database tables and columns: snake_case.
- Keep API keys, database credentials and JWT secrets in ignored `backend/config/config.php`; commit only `config.example.php`.

## Rules for AI assistants
- Read this file before editing and stay within the requested task scope.
- Do not add libraries/frameworks or change the planned database entities without asking first.
- Do not put passwords, keys, tokens or secrets in source code or Git.
- Do not edit generated/runtime files in `backend/logs/`.
- Make small, reviewable changes. Explain changed files and important design decisions.
- Never invent user actions, test results, AI prompts, credentials, API responses or live deployment URLs.
- Before finishing, run available syntax/structure checks and report what was and was not tested. Do not paste full code into the chat.
- Do not test anything yourselves unless I state that.
- Do not change `database/courtside.sql` tables, columns or constraints without asking first.
- Timestamps in the database are UTC.

- Keep browser implementation under frontend/js/ and Node regression tests under frontend/tests/; never replace a browser script with a test.
- Preserve the root and application .htaccess guards for private project paths and the backend rewrite rules. Only test against a disposable database when authorized.

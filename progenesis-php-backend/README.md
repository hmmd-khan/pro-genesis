# ProGenesis 2027 — Logo in Motion / Round 2 PHP backend

Backend-only source, version 2.0. Core PHP 8.1+ / PDO MySQL / MySQL 8+ or a compatible modern MariaDB. No Composer, Node.js, Laravel or other dependencies. No HTML/CSS/JavaScript frontend included. Use the API contract to build participant pages and the protected organiser dashboard later.

## Scope and confirmed requirements
- Independent website for Round 2 only. Registration and Round 1 animation submissions are external.
- Team and leader names are the only participant identification fields. Import registered teams from CSV.
- Organiser chooses duration in minutes and starts a single official countdown. Server/database UTC time determines the deadline. Cannot restart or extend the countdown from the current API.
- One Google Drive folder link per submission. The latest accepted submission counts; previous accepted links remain in history. No direct video upload.
- Round 1 marks imported from CSV (out of 70); Round 2 marks entered by an admin (out of 30). Combined results out of 100, published by an administrator after closure.
- The unseen Round 2 problem statement is deliberately absent from all project files.

## Files
- `public/api.php`: participant/session/timer/submission/ranking endpoints.
- `public/admin-api.php`: admin authentication, dashboard data, imports, timer controls, marking and results endpoints.
- `app/bootstrap.php`: PDO connection, sessions, CSRF, validation, official time, SQL transactions, ranking and login throttling.
- `app/http.php`: JSON API helpers and admin authorization.
- `app/admin-actions.php`: organiser commands, CSV import and scoring logic.
- `app/config.example.php`: copy to `config.local.php` during setup; no actual credentials supplied.
- `database/schema.sql`: schema for six tables (five business tables plus login rate limits).
- `scripts/create-admin.php`: CLI-only administrator account creation; password hashing, no default password.
- `examples/`: two sample CSV files.
- `tests/unit.php`: input and domain logic tests without database.
- `API.md`: endpoint contract for future frontend.
- `TESTING.md`: test coverage, integration checklist and deployment limitations.

## Later setup (reference only; do not install another MySQL server)
1. Keep your existing MySQL server; install PHP 8.1+ (prefer a currently supported release), including `pdo_mysql`, and check `php -v` and `php -m`. Add PHP to PATH if needed. You do not need XAMPP's bundled MySQL or Apache for local development.
2. Import `database/schema.sql` using MySQL Workbench or the MySQL CLI as a database administrator into a fresh local database. Do not use an existing live contest database for tests. Create a dedicated MySQL account with SELECT, INSERT, UPDATE rights on this database; schema creation is a separate privileged operation. Configure the actual host, port, user and password in a copy of `app/config.example.php` named `app/config.local.php`.
3. From the project directory run `php scripts/create-admin.php` and enter a username and 12–72 byte password (input may be visible). Keep that password private.
4. For local API development run `php -S 127.0.0.1:8000 -t public` from the project directory. The built-in PHP server is for development only. Visit `http://127.0.0.1:8000/api.php?action=health` to verify PHP and PDO MySQL. Once database configuration is in place, `api.php?action=status` should return the waiting state.
5. Use an HTTP client (or the eventual frontend) to test the API as described in API.md and TESTING.md. For production, use HTTPS and configure `public/` as the only document root, not the project root. The admin dashboard UI will be developed later, calling the existing admin API.

## CSV rules
UTF-8, optional BOM, exact header names, max 1 MB and 5,000 records per upload. Team names unique under database collation (case/accent-insensitive). Registered teams import is append-only and locked after start. Round 1 marks import can update existing scores without changing Round 2. Unknown teams, duplicate rows and out-of-range marks roll back the entire import. CSV examples are fictional.

## Technical defaults and decisions requiring review
- Duration range 1–1440 minutes; actual duration is not set. No pause, restart or emergency extension implemented.
- Tied totals share competition rank (1, 1, 3). Only teams with both scores appear in rankings; no automatic zero for a missing score. These policies need senior review. Publishing locks score changes until results are unpublished.
- Name matching is identification, not secure authentication; anyone with the matching names can impersonate a team. Physically verify participants onsite. Drive link syntax checking cannot prove access, ownership or originality. Archive actual files at the deadline; history only preserves URLs.
- Added technical defaults: separate admin/team cookies, CSRF rotation, 30-minute admin idle timeout, 24-hour participant idle timeout (subject to PHP session storage retention), persistent per-IP login throttling (10 admin or 120 participant attempts per 5 minutes, plus the original admin session limit). Tune limits for shared campus networks and configure trusted proxies at the web server.
- No own-work declaration, automatic Drive permission checks, disqualification workflow, admin audit logs, exports, multi-judge scoring, or emergency timer extension. These were suggested but not explicitly approved. Do not silently assume them.
- PHP syntax, unit tests and DB-independent HTTP smoke tests passed. MySQL integration tests were not executed because the build environment lacks PDO MySQL and a database server. This is a complete source implementation of the confirmed scope, not a production-certified deployment.

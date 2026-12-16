# API contract — V3 (one onsite competition)

Base URL for local development: `http://127.0.0.1:8000/`. Host the eventual frontend on the same origin. API responses are JSON with `ok` (boolean), and failures include `error`. Do not display any server log contents to participants. Preserve cookies between requests; admin and participant use separate PHP session cookies. All POST actions require a CSRF token obtained from the corresponding GET session endpoint. Tokens rotate after login/logout; use the returned token or fetch a new one. For JSON POSTs send `Content-Type: application/json`. CSV imports use multipart/form-data with `csv` (file) and `csrf` (string). All action names use `?action=...`.

## Participant — `api.php`

| Method | Action | Body / query | Response / behaviour |
|---|---|---|---|
| GET | health | none | PHP availability and PDO MySQL availability; no DB access |
| GET | session | none | `csrf`, `signed_in`; no DB access |
| GET | status | none | `phase`, `server_time`, `start`, `deadline`, `duration_minutes`, `results_published`, `scoring`, `capabilities`, `csrf`, `team`, `submissions` |
| POST | team-login | `csrf`, `team_name`, `leader_name` | `team`, fresh `csrf`; 401 on mismatch |
| POST | team-logout | `csrf` | fresh `csrf` |
| POST | submit | `csrf`, `drive_url`, `declaration: true` | 201 + `receipt` containing `submission_id`, `submitted_at`, `drive_url`; 409 outside open phase |
| GET | rankings | none | `published`, `rankings` (empty until published), `scoring`, `capabilities` |

`team` is null when signed out or contains `id`, `team_name`, `leader_name`. History is newest first with `id`, `drive_url`, `submitted_at`, `current`, `declaration` (true on accepted V3 submissions, null for pre-V3 records). Never pass team_id from participant form; server uses the session's team ID. `phase` is waiting, open, or closed. UTC ISO timestamps may contain six fractional digits; `start` and `deadline` are null before start. For countdown UI, calculate remaining time using server_time/deadline and monotonic elapsed browser time; refresh periodically (e.g. every 15–30 seconds, not every second). Client display is never authoritative. Score values from PDO may be decimal strings: use explicit numeric conversion for display only.

## Admin — `admin-api.php`

| Method | Action | Body / query | Response / behaviour |
|---|---|---|---|
| GET | health | none | same as participant health |
| GET | session | none | `csrf`, `signed_in` |
| POST | login | `csrf`, `username`, `password` | `message`, rotated `csrf` |
| POST | logout | `csrf` | `message`, rotated `csrf` |
| GET | status | none | official timer state, publication state, `scoring`, `capabilities` and `counts` (`teams`, `submitted_teams`, `pending_teams`, `submissions`, `fully_scored`) |
| GET | teams | none | `teams` including names, ID, R1/R2/total and submission count |
| GET | submissions | `team_id` query parameter | history for selected team; current flag and UTC timestamps |
| GET | rankings | none | preview of complete scores regardless of publication flag; `published` |
| POST | import | multipart `csv`, `csrf` | import registered teams; before start only |
| POST | import-round1 | multipart `csv`, `csrf` | import/update external previous marks only when enabled, header `team_name,round1_marks` |
| POST | duration | `csrf`, `minutes` | save duration (integer 1–1440) before start only |
| POST | start | `csrf` | start shared timer once; duration required |
| POST | scoring-settings | `csrf`, `include_previous` (boolean), `onsite_max`, `previous_max` (null when excluded) | set positive maxima; cannot reduce below existing scores or change while published |
| POST | score | `csrf`, `team_id`, `onsite_marks` | save marks up to configured onsite maximum; legacy `round2` alias accepted |
| GET | export-results | none | authenticated CSV of complete ranking rows, including configured maximum |
| POST | publish | `csrf` | publish after timer closes, at least one complete score required |
| POST | unpublish | `csrf` | hide results and permit score correction |

Admin actions except health/session/login require an authenticated admin session. POST success includes `message` and `csrf`. Ranking records have `rank`, `team_name`, `round1`, `round2`, `total`. Historical DB column names remain for compatibility. `scoring` contains `include_previous`, `onsite_max`, `previous_max`; maxima are decimal strings and can be up to 999999.99 (storage bound). `capabilities` contains `submission_declaration` and `results_csv_export` (true). Onsite-only totals ignore previous marks and require onsite marks only. Combined totals require both marks; missing is not zero. Ties use 1,1,3 pending final policy. CSV exports omit previous marks in onsite-only mode and neutralise formula-prefixed team names. Existing V2 settings remain 70/30 until the administrator explicitly changes them. Never render names or Drive URLs with innerHTML; escape text and build DOM safely. Do not expose admin credentials, CSVs or unpublished scores in frontend code.

Typical workflow: admin session → login → import teams → configure scoring → optionally import previous marks → set duration → start → review submissions → enter R2 marks → preview rankings → publish. Participant session → login → poll status → submit or resubmit while open → view receipt/history → rankings once published.

Status codes include 200 success, 201 submission saved, 400 validation/business-rule rejection, 401 missing/incorrect identity, 403 invalid CSRF, 404 unknown endpoint, 405 unsupported admin method, 409 participant conflict, 413 oversized JSON, 415 wrong content type, 429 login rate limit, and 500 configuration/server failure. Some legacy admin validation errors use 400. Always check both HTTP status and `ok`.

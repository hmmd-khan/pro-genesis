# Verification and test plan

## Executed during packaging
- PHP 8.4 CLI syntax check across all 8 PHP source/test files: passed.
- `php tests/unit.php`: 33 tests passed (name and URL validation, score ranges, boolean rejection, deadline boundary, timestamps, CSRF and password hashing).
- Local PHP HTTP server smoke tests: 6 passed (health, participant session/cookie, separate admin session, unauthenticated admin rejection, anonymous submission rejection, safe missing-configuration error).
- MySQL integration: NOT run; PDO MySQL and MySQL/MariaDB were unavailable in the build environment.

## Run once database is configured
Use a disposable local database with fictional teams and URLs. Never reset a live database to run these tests.

1. Import schema; verify six tables exist, create an admin account, login; verify wrong password rejected, protected API returns 401 when logged out, CSRF missing/wrong rejected on authenticated POST, sessions independent.
2. Import `examples/teams.csv`; test duplicate team, bad header and invalid name cause whole import to roll back. Import `examples/round1_marks.csv`; test unknown team, duplicate and out-of-range marks cause rollback. Confirm R1 values.
3. Team login with exact matching names, try incorrect names. Team A cannot pass Team B's ID to change the submission owner. Before start, team submissions must be rejected.
4. Set a one-minute test duration; start once, then login from a second session and compare deadlines. Refresh page/client. Attempt another start, duration change, and team import: all rejected.
5. Submit validly formatted fake Drive folder URL then a second one; confirm receipt and timestamps, both links preserved, latest marked current. Test malformed URL and anonymous submit. Test two simultaneous submissions. The actual Drive files are not checked.
6. After expiration, submit again and expect 409. Change client clock and retry: no effect. Confirm exact deadline boundary, concurrent requests and correct UTC behavior.
7. Enter R2 marks for sample teams, verify imported R1 untouched. Reimport R1 marks, confirm R2 untouched. Test 0, fractional, maximum and invalid marks.
8. Check rankings not public before publishing, then publish after closed; verify totals, ties and missing score policy. While published, mark edits and R1 import should fail. Unpublish, correct, publish again. Verify no private names beyond team name or Drive links in public rankings.
9. Test rate limits under a realistic campus network, session lifetime, admin logout and repeated login attempts, CSV limits, and error logs without leaking secrets. Load test at expected participation count.
10. Deployment checklist: production PHP server and HTTPS, private config outside document root, least-privilege MySQL account, database backup, access-log review, admin password policy, trusted proxy configuration, actual Drive archiving and onsite identity verification. Approve tie and missing-score policy. Test network failure fallback before event.

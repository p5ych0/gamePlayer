# Verification

- Clean-copy Docker Compose gate: `bash scripts/coverage.sh`.
- PHP 8.5.11, PHPUnit 13.5.4, PCOV 1.0.12.
- 45 tests, 164 assertions; 113 PHP files with zero rule violations.
- All 20 checker mutation fixtures rejected; clean boundary controls passed.
- Line coverage: 93.70% (788/841). Local report: `coverage/run-Z30IV9ln/html/index.html`.
- `php examples/funds.php` produced 2790/3010 available CHIP units, no remaining holds, and passed journal reconstruction. These are 1395/1505 whole chips; no external provider was contacted.
- An actual Octane deployment and the cross-package PostgreSQL integration are not covered by this standalone gate.
- No migrations, version changes or publication.

The integration regression suite additionally exercises the core memory adapter
under real Swoole coroutines, including foreign reads/writes and rollback recovery.

A separate real Laravel Octane host at `/home/ck/Work/gameOctane` now verifies these
packages through authenticated HTTP requests and a server restart; see its
`docs/VERIFICATION.md`. This standalone PCOV gate remains framework-independent.

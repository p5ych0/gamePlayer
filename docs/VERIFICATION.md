# Verification

- Verified locally on 2026-12-19 through Docker Compose with a clean container workspace and the local PCOV image.
- PHP 8.5.11, PHPUnit 13.5.4, PCOV 1.0.12.
- 50 tests, 211 assertions, 115 PHP files with zero rule violations.
- All 20 checker mutation fixtures rejected and clean boundary controls passed.
- PCOV line coverage reached 94.06% (807/858, rounded from Clover). The local report is `coverage/run-yaBqCap7/html/index.html`.
- `php examples/funds.php` produced 2790/3010 available CHIP units, no remaining holds, and passed journal reconstruction. These are 1395/1505 whole chips. The provider is a local fake.
- An actual Octane deployment and the cross-package PostgreSQL integration are not covered by this standalone gate.
- No migrations, version changes or publication.

The reversal and provider-reference cases in `PostingIntegrityTest` both failed
on the original checkout. The current suite covers replay after a clock change,
outer rollback, direct correction attempts and both orders of conflicting and
legitimate provider confirmations. `OutboxLeaseTest` exercises bounded polling,
lease recovery and bytewise ordering of numeric IDs.

The integration regression suite additionally exercises distinct correction
IDs racing in two independent processes, PostgreSQL history selection and
rollback, owner-only projections and the core memory adapter
under real Swoole coroutines, including foreign reads/writes and rollback recovery.

A separate real Laravel Octane host at `/home/ck/Work/gameOctane` now verifies these
packages through authenticated HTTP requests and a server restart. See its
`docs/VERIFICATION.md`. This standalone PCOV gate remains framework-independent.

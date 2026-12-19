# Verification

- Verified locally on 2026-12-19 through Docker Compose with a clean container workspace and the local PCOV image.
- PHP 8.5.11, PHPUnit 13.5.4, PCOV 1.0.12.
- 69 tests, 340 assertions, 121 PHP files with zero rule violations.
- All 20 checker mutation fixtures rejected and clean boundary controls passed.
- PCOV line coverage reached 94.62% (879/929, rounded from Clover). The local report is `coverage/run-gss19player/html/index.html`.
- `php examples/funds.php` produced 2790/3010 available CHIP units, no remaining holds, and passed journal reconstruction. These are 1395/1505 whole chips. The provider is a local fake.
- An actual Octane deployment and the cross-package PostgreSQL integration are not covered by this standalone gate.
- No migrations, version changes or publication.

## Match ownership and terminal replies

On the original `8b78bfb` checkout, `MatchInstanceBindingTest` activated a
second instance against an occupied engine/match pair. The regression now
checks that the second hold remains releasable and the first instance can
settle and replay. Further cases check concurrent Fiber ownership, rollback,
distinct engine namespaces and unfunded history across instances.

`TerminalReferenceReplayTest` reproduced a false reconciliation entry on the
same checkout. It covers direct top-up replies and authenticated withdrawal
events, including failed withdrawals. Omitted references preserve the pending
reference. Explicit replacements and changed outcomes still reach reconciliation.

The PostgreSQL integration suite runs `PlayerActivationRaceTest` through
two independent PHP processes with separate connections at a start barrier.
They invoke GamePlayer services without placing a lobby item or creating a
game session. One instance wins, concurrent retries on that instance succeed,
and settlement plus release restore both available balances. A separate test
rolls back the outer transaction and retries from the other instance. The
same harness races two confirmations without a reference, then replays both
and checks the database digest, single posting and retained reference.

## Related regressions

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

## Posting order and lifecycle

The working tree based on `3e98a7d` includes `PostingHistoryTest` for a
correction posted after the clock moved backwards. `FundedHistoryTest`
verifies a delayed payout and rejects an unrelated hold on the same instance.
The integration suite adds an intervening withdrawal, rollback and retry.
A payout reference must belong to the exact settled reservation and asset.
Closure tests cover active funds, unfinished history and terminal profiles.
The PostgreSQL suite also checks publication order with independent writers
for one owner across multiple assets. See the integration project's
`docs/PLAYER-READS.md` for the index comparison and concurrency evidence.

## Closure and delivery

The standalone suite rejects closure with an outstanding top-up, an
unresolved withdrawal, an open hold or unreturned withdrawable funds.
It exercises late confirmation, reversal, replay and explicit archival of
non-withdrawable points. These tests also verify that new journal postings
cannot create an inaccessible balance after closure. A repeated delivery
failure leaves a pending operation with bounded retry frequency. Separate
PostgreSQL tests exercise independent processes and database rollbacks.

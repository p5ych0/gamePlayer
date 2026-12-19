[![CI](https://github.com/p5ych0/gamePlayer/actions/workflows/ci.yml/badge.svg)](https://github.com/p5ych0/gamePlayer/actions/workflows/ci.yml) ![Coverage](https://img.shields.io/badge/coverage-94.08%25-brightgreen) ![Tests](https://img.shields.io/badge/tests-57%20passing-brightgreen) ![PHP](https://img.shields.io/badge/PHP-8.5-blue)

# GamePlayer

Independent player profiles, exact balances, play reservations, transfer recovery
and private histories. The production package depends on PHP 8.5, JSON and
mbstring only. It has no CardGames, GameLobby, Laravel, database or payment-provider
dependency.

This development package is available from GitHub without a tagged release.
The integration application in [GameLobby](https://github.com/p5ych0/gameLobby/tree/main/integration)
supplies the complete multi-package example. This repository can also be tested independently.

## Installation

Clone `https://github.com/p5ych0/gamePlayer.git` and use the Docker commands below.
To install it into another Composer project before a tagged release:

```bash
composer config repositories.gameplayer vcs https://github.com/p5ych0/gamePlayer.git
composer require p5ych0/gameplayer:dev-main
```

Local development can instead use a Composer path repository pointing to `../gamePlayer`.

## Run and test

```sh
bash scripts/check.sh
bash scripts/coverage.sh
```

Both commands use Docker Compose and a fresh container workspace. The coverage
command builds PCOV and writes HTML, Clover, JUnit and text artifacts under
`coverage/run-*`. PCOV measures line coverage, not branch coverage. The source
checker enforces strict typing, explicit imports, no mutable global/static state,
300 lines per file and 40 per function, including tests. Mutation controls verify
the checker itself. A prepared PHP environment can run `composer install`,
`composer check` and `php examples/funds.php` directly.

The financial example uses a local fake provider and a supplied engine result.
It creates two profiles with 1,500 whole chips each, holds 600 per participant,
returns 595/605, and withdraws 100 from the first profile. The final balances are
1,395 and 1,505 whole chips. Repeated settlement and dispatch do not duplicate
money movements. It does not run a game or contact a real payment service.

## Profiles and actions

`PlayerId` supports validated external string IDs, including numeric IDs and UUIDs.
`ProfileRepository` stores an independent `PlayerProfile`. `ProfileViews::public`
contains only identity, display name and status. `ProfileViews::private`,
`BalanceHistory::page` and `GameHistory::page` require a verified `PlayerContext`
belonging to the requested player. Construct that context from authentication,
never from client JSON.

`ActionService` combines registered `PlayerActionHandler` objects, an `ActionPolicy`
and an engine-supplied `ActionTarget`. It rechecks the current profile and target
when executing a typed `PlayerCommand`; the target also checks controller and
revision atomically. `examples/actions.php` registers join, leave, ready, play and
spin using the same adapter. No action-specific state is added to a profile.
Blocking prevents new play and transfers; it does not erase holds or stop service
settlement and already-started transfer confirmation. A leave action can remain
available through its declared policy.

Use `Blocked` for a reversible suspension. The host disconnects the player
and applies the engine's timeout policy. Restore `Active` before allowing
reconnection. The player can remain blocked throughout settlement.
Only a verified host administrator changes profile status.

| Current status | Requested status | Outcome |
| --- | --- | --- |
| Any | Same status | Idempotent success |
| Active | Blocked | Suspend new play and transfer intents, preserve existing obligations |
| Blocked | Active | Permit new authorized actions and explicit withdrawals again |
| Active or Blocked | Closed | Check every condition below under the profile lock |
| Closed | Active or Blocked | Reject permanently |

Closure requires completed participation, no waiting or active holds,
no pending top-ups or withdrawals and no remaining withdrawable funds.
Release waiting holds or settle started games under the host rules first.
If a late deposit or refused withdrawal leaves a balance, the host must
restore authorized access and obtain a separate withdrawal instruction.
Closure creates no posting, payout or transfer. Failed checks preserve the
previous status. A host may retry after resolution or restart. A committed
close freezes further postings, including corrections, and keeps existing
receipts, journals, histories and balances intact.

Assets are withdrawable by default. The host may designate points for
read-only retention using `new AssetDefinition(new AssetId('POINT'), 1, withdrawable: false)`.
Supply the same trusted `Assets` definition to the profile repository and
all accounting services. A nonzero balance in an unknown asset prevents
closure. Nonwithdrawable assets reject withdrawal intents even while active.

Implement `PlayerStore::hasActiveParticipation`, `hasPendingTransfer` and
`accountsOf` in the profile transaction. Include all hosted rounds and any
obligations of a sole operator in the host guard. Admissions, transfer intents
and postings must lock and recheck the profile. Closure reads the committed
owner rows under that lock without taking additional account locks.

## Exact funds and participation

`Amount` has an `AssetId` and nonnegative integer units. `Assets` declares explicit
precision: CHIP has two units per whole chip. Use `Assets::whole` for whole-chip
input; a half-chip is one CHIP unit. Conversion, arithmetic and total balances
check overflow. Unknown assets, floats, implicit conversion and zero transfer or
contribution amounts are rejected. A zero final payout is valid.

`Balance` separates available, reserved-for-play and reserved-for-withdrawal funds.
`PlayerFunds` is a trusted application accounting interface; public endpoints must
apply owner authorization. There is no profile balance setter. Persistence SPI
methods are for trusted adapters, not request handlers.

`Reservations::reserve` binds money to engine, instance, participation, optional
seat, role and expiry. Open holds cannot reuse a participation, player role or
physical seat. Active reserves cannot expire or be released. For a waiting
participant, `release` returns the full hold. A new request requires fresh
consent and a new reservation ID.

Allocate each match ID once per engine, across all its instances. Under the
engine/match settlement lock, the first `activate` binds that pair to the
instance in the same transaction as the transition from held to active.
An unfunded game-history start establishes the same binding without a wallet.
An outer rollback undoes a new binding. Once committed, other participants
can use that instance and an identical activation can be retried. A conflicting
instance receives a domain error and its held reserve remains releasable.
Different engines can reuse a local match ID.

`Settlements::settle` validates every active reservation and all player/house
contributions together. The final supply of each asset must match its initial
supply; unknown recipients, changed contributions and missing reserves reject
the whole transaction. Only final balances are returned, never the starting stack
plus winnings. The same engine/match result is idempotent even under a new command
ID; changed results conflict. A house bank is a separately reserved house role.

`MoneyBook` appends balanced journal entries, including the external control
account for top-ups and withdrawals. `LedgerAudit::verify` rebuilds the projection
from that immutable journal. Use `MoneyBook::compensate` for a full reversal.
The claim on the original posting, the compensating entry and the balance changes
commit together. Retrying the same correction ID returns the first receipt.
A different correction ID conflicts. Direct postings cannot use the correction
type or `correction_of` marker. Reserved funds follow their own lifecycle.

## Provider boundary and recovery

Implement `TopUpProvider`, `WithdrawalProvider` or both and register trusted
instances in `ProviderRegistry`. A `TransferRequest` carries a stable local ID,
player, exact amount and provider ID. Serialized work never contains PHP classes,
URLs, closures or live provider objects.

`PlayerFundsService::topUp` and `withdraw` commit an intent and durable outbox item.
Withdrawal also moves available funds into its own hold. These methods return a
receipt and perform no provider I/O. After the **outer** transaction commits, call
`TransferWorker::dispatch`, or have a worker poll `TransferOutbox::due`. Polls
return up to 50 IDs by default. Set a limit from 1 to 1000 and poll again after
claiming work. Eligibility uses the later of the due time and lease expiry,
with bytewise ID order for ties. Each claim rechecks eligibility under lock.
Dispatch inside a transaction is rejected. Real provider clients must not retain the
current request or player in shared mutable fields.

Validate request and provider limits before creating an intent. Operation
IDs and optional provider references accept 1 to 128 UTF-8 bytes, with no
outer whitespace or ASCII control characters. Each provider must derive a
stable reference within that limit from the full ID.

The outbox records `provider-unavailable` for a `ProviderUnavailable`
exception, `provider-response-rejected` for invalid results or correlation
failures and `provider-outcome-unknown` for an ambiguous transport outcome.
All three keep the intent pending. Only a confirmed refusal releases a
withdrawal hold. A valid pending reply schedules another poll in 30 seconds.
On delivery errors the delay by attempt number is 30, 30, 60, 120, 240,
480 and then 900 seconds. Monitor unresolved work and investigate persistent
validation failures. Unexpected local failures propagate to the host and
the 120-second delivery lease provides recovery after a crash.

An expired delivery lease is recovered
through the provider's `status` API. Non-idempotent providers are never blindly
resent. A provider that explicitly guarantees idempotency can retry the same key
after reconciliation. Confirmation validates direction, player, amount, asset,
provider, provider reference and authenticated event identity before posting.
Event IDs are deduplicated independently of provider references. An omitted
reference preserves the one already recorded. For example, pending with R1
followed by two successful confirmations without references credits a top-up
once, keeps R1 and creates no reconciliation entry. A different late status or
an explicitly different reference goes to reconciliation even if another
operation owns that reference. Only a pending transfer may claim a reference.
Verify webhook authentication before constructing a `VerifiedProviderEvent`.

`tests/Support/ScriptedProvider.php` models success, refusal, pending status,
timeouts before delivery and after remote execution, and repeated responses.
`examples/LocalProvider.php` is a small fake for the runnable example.

## Histories and worker ownership

Balance history is derived from actual journal movements and includes UTC time,
sequence, exact amount, bucket deltas, resulting balance and operation/game
correlations. Attempts without movement appear only in the operation log.
Game history has one engine/match/player record, optional lobby placement, exact
score fractions, contributions, final returns, net units and journal references.
Paid history is checked against activation and final settlement. Free games need
no wallet and produce no zero-value reserves. Neither history contains cards,
private game snapshots or random keys.

The two histories use different ordering keys. Use the page's `next` cursor
as `HistoryQuery::after` with unchanged filters. Keep both integer fields
and preserve the returned order.

- Balance statements follow journal sequence, then posting timestamp. A
  deferred settlement samples the injected `Settlements` clock under the
  account locks. Its posting time can differ from the match's `completedAt`.
  Clock skew can move a timestamp backwards. The next posting still follows
  the prior cursor. Inclusive date filters apply to the recorded posting time.
- Game pages use start time, then sequence. The original completion time and
  payout fingerprint stay fixed across worker retries. A funded result must
  reference its actual settlement. The only optional additional entry is the
  reserve from that same player's settled participation, validated against the
  match, engine, instance, asset and reservation ID.
- For a current balance comparison use the latest movement for each asset
  without restricting operation types. An empty statement has no such row.
  Pages are live reads. A null cursor means no further row was visible on
  that read. Refresh to discover subsequently committed movements.

Before allocating journal sequence numbers, writers lock affected accounts
and then the owner profiles in stable order. This keeps different assets from
publishing out of order in a combined owner statement. Locks must survive
nested service calls until the outer transaction ends. Callers grouping
multiple postings must prelock the full account and profile sets in that order.

`HistoryQuery::matches` and `HistoryPager::page` receive the record kind.
Use `HistoryCursor::sortKey` for the corresponding comparison and cursor.

All filtering and pagination happen after owner authorization. Storage adapters
implement `history`, `activeReserves` and `readyTransfers` for targeted reads.
Use `HistoryProjection` to derive one private row per affected owner and
`HistoryPager::fromSorted` for ordered results with one lookahead row.
Activation checks can narrow the match to one participation. Final settlement
always reads every active reservation for the engine and match. `MemoryStore`
detaches records and rejects another Fiber's access to an unfinished transaction;
it is for local applications and tests. Production adapters implement `PlayerStore`
and the shared `Transaction` boundary, including locks for absent keys and
append-only records. Nested services join the caller and never commit it.

For future Octane use, keep request contexts, engine instances and transaction
connections scoped to a request or job. Immutable definitions can be shared.
Do not suspend a coroutine or perform external I/O inside a transaction. The standalone tests verify ownership and rollback. The separate
[Octane host](https://github.com/p5ych0/gameOctane) verifies real HTTP worker reuse,
request isolation and restart; see its documented configuration boundaries.

Memory adapters identify transaction owners by process, Swoole coroutine and PHP
Fiber. They reject cross-owner reads, writes and nested operations while a
transaction is active. Continue to construct adapters per request or job; this
defensive guard does not make a shared mutable Octane singleton appropriate.

### Pending credit capacity

Before accepting a new top-up, the service reserves asset-wide integer headroom
under the control-account lock. Issued funds plus all pending top-ups must fit
`PHP_INT_MAX`. This deliberately excludes the extra negative control-account
unit at `PHP_INT_MIN`: issued funds must remain redistributable to one owner.
Pending funds are not spendable. Every issuance through the journal observes
this limit, including direct credits and corrections; game redistributions and
reserve refunds do not consume new headroom. A terminal result releases its
promise atomically with posting; unknown outcomes retain it across restart.
A known Pending provider status is polled again rather than resubmitted.
Runtime failures while posting a provider response are recorded for
reconciliation as `provider-confirmation-failed`, leaving the intent pending.

[LedgerAudit::verify](docs/LEDGER-AUDIT.md) reconciles these promises,
the issuance ceiling and posted balances in one read-only snapshot.

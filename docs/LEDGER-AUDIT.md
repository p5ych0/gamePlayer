# Ledger reconstruction and reconciliation

Each stored journal key must match the embedded string ID exactly. The unique
keys therefore enforce unique entry IDs even for decimal strings. Sequence
numbers must be distinct positive integers. Gaps from rollbacks or other history
events are valid. A mismatch stops reconstruction without changing the store.
This checks internal consistency, not authenticity against an external backup.

Reconstruction validates the immutable journal fingerprints in sequence order. Each
posting first accumulates and validates all affected accounts in a temporary map,
then applies those accounts in place to the reconstruction. Untouched accounts are
neither copied nor revalidated. The regular posting projection still returns a copy
so callers can retain their previous balances for owner history deltas.

`PlayerStore::readSnapshot` provides one coherent read view for reconciliation.
PostgreSQL uses a new REPEATABLE READ READ ONLY transaction. An already active
transaction is rejected without changing its isolation, committing or rolling it
back; callers must reconcile outside their write transaction. MVCC permits ordinary
writers while the audit is reading. MemoryStore keeps the execution owner and
rejects writes inside its snapshot. Errors do not turn into automatic retries.

A store implementing `OrderedJournalSource` can supply records in strictly
increasing sequence order under the snapshot. The verifier checks keys and
order while streaming and retains the reconstructed account map. Other stores
use the existing scan and sort. The explicit `rebuild()` API remains available
for callers that need the complete projection. A store must expose every
journal record exactly once, including malformed records, or fail the read.

In the same snapshot, LedgerAudit::verify sums only pending top-ups per
asset with checked integer arithmetic. Both the scan and SQL projection
reject missing or unknown transfer statuses and directions. Journal overflow
during verification also raises DomainException with the arithmetic cause.
Each capacity must match this sum.
A missing row is valid only with no promises, and retained zero counters
are valid. Withdrawals and terminal results never consume credit capacity.
For every control account the reconstructed issuance plus pending credits
must fit PHP_INT_MAX. A discrepancy raises DomainException without changing
accounts, transfers, capacity or provider state. Rebuild still reconstructs
posted accounts only.

Stores can implement PendingTopUpSource to project one amount per pending
top-up. Other stores use the transfer scan. The PostgreSQL reader filters
the original transfer documents in SQL independently of derived status
columns and returns only the amounts. A full audit still examines transfer
history and belongs outside the request path.

Settlement identity sorts only the fingerprint's payout list by exact bytewise
reservation ID. The original result representation and frozen game settlement plan
remain unchanged. Duplicate payouts remain invalid and every other field remains
part of settlement identity.

Owner balance history always contains `correction_of`: the original journal ID for
a compensation, and null for normal movements. This does not include the original
entry's other owners or private details.

Run `php scripts/audit-benchmark.php SIZE [repeat]` inside the package Compose PHP
service. Sizes 1000, 10000 and 100000 exercise the projection loop; repeat cycles
100 players across two assets. Setup and journal I/O are not part of this microbenchmark.
The 15 second budget records partial progress rather than extrapolated timings.
The validation counter follows the accounts actually processed by each algorithm.

`php -d memory_limit=1536M scripts/rebuild-benchmark.php SIZE` separately measures
full MemoryStore reconstruction including journal decoding, fingerprints and sorting.
Fixture insertion is excluded; reported peak memory includes the retained fixture.

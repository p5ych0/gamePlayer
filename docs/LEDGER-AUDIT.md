# Ledger reconstruction and reconciliation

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

# TGParty wallet port — verified source invariants

Source files reviewed on TGParty `main`:
- `Modules/Wallet/FEATURE.md`
- `Modules/Wallet/Services/Ledger/CoinCredit.php`
- `Modules/Wallet/Services/Ledger/CoinDebit.php`
- `Modules/Wallet/Services/Ledger/CoinReclaim.php`
- `Modules/Wallet/Support/CoinBalance.php`

## Confirmed ownership and behavior

The source feature document defines the coin balance as `users.coin_balance`, with the authoritative movement history in `user_coin_logs`. It explicitly prohibits direct balance assignment/increment by feature callers. The approved source paths are the ledger services `CoinCredit`, `CoinDebit`, and `CoinReclaim`.

The port must preserve these invariants:

1. **Atomic balance + ledger:** balance change and corresponding ledger line commit or roll back together.
2. **Idempotent credit/debit:** operation keys are unique per user and replayed operations do not mint or spend again.
3. **Debit guard:** conditional balance decrement rejects insufficient funds without leaving a ledger line or consuming a retryable key.
4. **Reclaim guard:** reversals cannot drive the balance below zero and must create a matching negative ledger movement.
5. **Ceiling and numeric validation:** credit rejects non-positive/non-finite values and enforces the source balance ceiling.
6. **After-commit effects:** recharge events and cache invalidations occur after successful commit, not before.
7. **Audit provenance:** admin-issued adjustments preserve actor and reason metadata.
8. **Feature boundary:** wallet documentation distinguishes coin wallet from dollar withdrawals and agency-owned diamonds; these are separate domains and cannot be collapsed into one balance.

## D1 port implications

- Use integer minor units / integer coin quantities only where the source's validated domain permits it; do not use floating point for stored balances.
- Use D1-supported transactional batches/transactions and conditional SQL updates. Verify the actual D1 transaction semantics before implementation.
- Model a ledger with a unique constraint on the (Happy Live user ID, idempotency key) pair, plus immutable movement rows and before/after reconciliation fields.
- Every mutation endpoint must derive the Happy Live identity from the trusted server-side session bridge. The caller cannot choose another user's identity.
- Admin adjustment requires a separately authorized admin principal, permission check, actor ID, reason, audit record, and a single atomic operation.
- Replayed debit must not re-deliver the purchased item; replayed credit must not issue duplicate rewards.
- Rebuild report queries and exports from ledger facts; never calculate current balance by trusting client values.

## Explicitly blocked from implementation at this stage

No wallet balance, payment, dollar withdrawal, agency diamond, gift settlement, or financial report tables have been added to the foundation migration. The Laravel implementation has many integrations and cross-feature callers. Before porting these, enumerate every caller and test its transaction boundary, idempotency key, refund/reversal behavior, event timing, and report reconciliation.

The existing Happy Live D1 and its user/session schema remain outside this port. The internal voice-room UI remains deferred.

-- #284 one-off — legacy VIP rows bought under the doubled-days formula.
--
-- Before this card's fix (VipService::buyVips(), 'buy-vips-per'), a qty>1
-- purchase stored `days = o_vips.expire * qty` on the users_vips row. Every
-- activation path (VipCommon::updateVipUsage / ::assignWaresToUser) computes
-- the real grant as `addDays(days * qty)`, so an unactivated row still
-- carrying that pre-fix `days` value will activate at `expire * qty * qty`
-- days instead of `expire * qty` the day someone finally uses it — the exact
-- bug #284 closed for NEW purchases, still latent on any OLD row nobody has
-- activated yet.
--
-- This is a PER-CLIENT DATA OPERATION, not a migration (see
-- feedback-per-client-data-ops-are-never-migrations.md): it touches rows
-- that predate the fix on ONE installation's data, not the schema, and it
-- runs at most once per client, by hand, after the counts below are read and
-- approved. It must never be wired into `migrate`.
--
-- SCOPE, DELIBERATELY NARROW:
--   - Only `receive_type = 'buy-vips-per'` (buyVips()/buy-vip-percentage).
--     buyVip() (qty stacks price, not days) and the now-deleted
--     buyVipWithActive() ('buy-with-active') never had this bug — see their
--     own history in VipService.php — and are NOT touched here.
--   - Only rows where `days = o_vips.expire * qty` — i.e. rows that
--     actually match the broken formula. A row a panel admin hand-edited
--     afterward, or that happens to coincide numerically (qty=1 always
--     matches trivially and is excluded by `qty > 1`), is left alone.
--   - `using = 1` (already activated) rows are LEFT UNTOUCHED. Their
--     `expire` timestamp was already computed once, at activation time, off
--     the bad `days`, and is already live on the user's account; rewriting
--     `days` now would not correct anything already granted and could only
--     make a future re-activation (VipCommon::updateVipUsage only recomputes
--     `expire` `if ($userVip->using == 0 ...)`) disagree with what the user
--     already has. Whether to claw back time already granted to `using=1`
--     rows is the owner's call, not this script's — see the note at the
--     bottom for where that would go if ever authorized.
--   - `using = 0` (bought, not yet activated) rows are corrected: nothing
--     has been granted off them yet, so dividing `days` back down to the
--     per-unit value fixes the row before it can ever activate wrong.
--
-- HOW TO RUN (by hand, never wired into deploy/CI):
--   1. Run STEP 1 alone. Read the counts. If `to_fix_using_0` is 0, stop —
--      there is nothing to do on this installation.
--   2. Run STEP 2 alone. Confirm the backup table exists and its row count
--      matches `to_fix_using_0` from STEP 1.
--   3. Run STEP 3's dry-run SELECT (still read-only) and eyeball a few rows:
--      `new_days` must equal `o_vips.expire` for every row shown.
--   4. Only then uncomment and run the UPDATE block inside STEP 3, inside
--      the SAME session as the transaction control statements (BEGIN and
--      COMMIT must not straddle two `mysql` invocations, or a killed
--      connection leaves the transaction open on the server with no client
--      left to commit or roll it back).
--   5. Run STEP 4 to verify: `remaining_using_0` must be 0, `untouched_
--      using_1` must equal STEP 1's `using_1` count exactly (proving nothing
--      active was touched), and `backup_row_count` must still match STEP 1's
--      `to_fix_using_0`.
--
-- Every statement below is timed out at 5 seconds (MariaDB `max_statement_
-- time`, milliseconds) so a lock wait or an unexpectedly large scan on a
-- live installation fails loudly and fast instead of holding users_vips.

-- ============================================================================
-- STEP 1 — count only. Read-only. Safe to run any number of times.
-- ============================================================================

SET STATEMENT max_statement_time=5000 FOR
SELECT
    uv.using,
    COUNT(*) AS row_count
FROM users_vips uv
JOIN o_vips ov ON ov.id = uv.vip_id
WHERE uv.receive_type = 'buy-vips-per'
  AND uv.qty > 1
  AND uv.days = ov.expire * uv.qty
GROUP BY uv.using;

-- Expect two rows: using=0 (to fix) and using=1 (left alone, reported only).


-- ============================================================================
-- STEP 2 — backup. Snapshots the EXACT rows STEP 3 will touch (using=0 only)
-- before anything is written. Idempotent guard: refuses to run a second time
-- over an existing backup from the same day so a re-run cannot silently
-- overwrite the one copy of the pre-fix values.
-- ============================================================================

SET STATEMENT max_statement_time=5000 FOR
CREATE TABLE IF NOT EXISTS oneoff_2026_09_29_vip_qty_legacy_rows_backup (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    vip_id BIGINT UNSIGNED NOT NULL,
    qty INT NOT NULL,
    days_before INT NOT NULL,
    ovip_expire INT NOT NULL,
    backed_up_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Run this SELECT COUNT(*) first — must be 0 before the INSERT below, or the
-- backup already exists (from a prior run) and must be reviewed, not
-- overwritten.
SELECT COUNT(*) AS existing_backup_rows FROM oneoff_2026_09_29_vip_qty_legacy_rows_backup;

SET STATEMENT max_statement_time=5000 FOR
INSERT INTO oneoff_2026_09_29_vip_qty_legacy_rows_backup
    (id, user_id, vip_id, qty, days_before, ovip_expire, backed_up_at)
SELECT
    uv.id,
    uv.user_id,
    uv.vip_id,
    uv.qty,
    uv.days AS days_before,
    ov.expire AS ovip_expire,
    NOW()
FROM users_vips uv
JOIN o_vips ov ON ov.id = uv.vip_id
WHERE uv.receive_type = 'buy-vips-per'
  AND uv.qty > 1
  AND uv.days = ov.expire * uv.qty
  AND uv.using = 0;

-- Verify: this must equal STEP 1's `using=0` row_count.
SELECT COUNT(*) AS backup_row_count FROM oneoff_2026_09_29_vip_qty_legacy_rows_backup;


-- ============================================================================
-- STEP 3 — the fix. `days` is exactly divisible by `qty` here by
-- construction (the WHERE clause only matches rows where
-- days = expire * qty), so `days / qty` is an exact integer recovery of the
-- per-unit value the row should have stored — never a rounded approximation.
-- ============================================================================

-- --- DRY RUN (read-only; run this first and inspect the output) -----------
SET STATEMENT max_statement_time=5000 FOR
SELECT
    uv.id,
    uv.user_id,
    uv.qty,
    uv.days AS current_days,
    ov.expire AS ovip_expire,
    (uv.days / uv.qty) AS new_days
FROM users_vips uv
JOIN o_vips ov ON ov.id = uv.vip_id
WHERE uv.receive_type = 'buy-vips-per'
  AND uv.qty > 1
  AND uv.days = ov.expire * uv.qty
  AND uv.using = 0
ORDER BY uv.id
LIMIT 50;
-- Every `new_days` value above MUST equal that row's `ovip_expire`.

-- --- LIVE RUN (commented out on purpose — uncomment only after STEP 1, 2
-- and the dry-run above have all been read and match expectations) --------
-- START TRANSACTION;
--
-- SET STATEMENT max_statement_time=5000 FOR
-- UPDATE users_vips uv
-- JOIN o_vips ov ON ov.id = uv.vip_id
-- SET uv.days = uv.days / uv.qty
-- WHERE uv.receive_type = 'buy-vips-per'
--   AND uv.qty > 1
--   AND uv.days = ov.expire * uv.qty
--   AND uv.using = 0;
--
-- -- Read the affected-row count the client reports here BEFORE committing.
-- -- It must equal STEP 1's `using=0` row_count / STEP 2's `backup_row_count`.
--
-- COMMIT;
-- -- (or ROLLBACK; if the affected-row count above did not match)


-- ============================================================================
-- STEP 4 — verify, after the live run.
-- ============================================================================

SET STATEMENT max_statement_time=5000 FOR
SELECT
    (SELECT COUNT(*)
       FROM users_vips uv JOIN o_vips ov ON ov.id = uv.vip_id
      WHERE uv.receive_type = 'buy-vips-per' AND uv.qty > 1
        AND uv.days = ov.expire * uv.qty AND uv.using = 0) AS remaining_using_0,
    (SELECT COUNT(*)
       FROM users_vips uv JOIN o_vips ov ON ov.id = uv.vip_id
      WHERE uv.receive_type = 'buy-vips-per' AND uv.qty > 1
        AND uv.days = ov.expire * uv.qty AND uv.using = 1) AS untouched_using_1,
    (SELECT COUNT(*) FROM oneoff_2026_09_29_vip_qty_legacy_rows_backup) AS backup_row_count;

-- Expect: remaining_using_0 = 0, untouched_using_1 = STEP 1's using=1 count
-- (unchanged), backup_row_count = STEP 1's original using=0 count.


-- ============================================================================
-- NOT part of this script, by design: `using = 1` rows.
-- ============================================================================
-- If the owner later decides an already-activated row's granted time should
-- also be corrected, that is a SEPARATE decision (it changes what a user
-- already has, not just what a future activation would compute) and needs
-- its own one-off script, its own backup, and its own explicit sign-off —
-- not an extension of this one. Do not fold that decision into this file
-- after the fact; write a new dated script instead, exactly like this one
-- had to be written new rather than reopening an older one.

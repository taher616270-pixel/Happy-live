# Feature tests

For a feature developer. It covers what your tests may depend on, and one rule about the `app_features` table. The feature
contract is in `docs/FEATURE-CONTRACT.md`. The Arabic version is [FEATURE-TESTS.ar.md](FEATURE-TESTS.ar.md).

## 1. Shared test tools of the base

The base ships test tools that features use: the classes in `tests/Concerns`, `tests/Support`, `tests/TestCase.php`, and the
helpers of the app kit's tests. A name in them that a feature can use is part of what the base promises.

- A shared name is never removed or renamed in one step.
- To rename one, keep the old name as an alias of the new one and mark the old one `@Deprecated`.
- The old name is deleted only when no published feature uses it any more.
- Do not name a helper of your own `run()`, `call()` or `post()` in a test class: they clash with `TestCase` methods
  (`run()` is `final`, and the class dies at load).

## 2. What a feature test may import

A test of a feature imports from:

1. the base, and
2. the features listed in that feature's `requires` (in `feature.json`).

Nothing else. In particular, never import from the `Tests/` folder of another feature. Test files of a feature are not an API and
carry no promise to stay the same: the other feature may move, rename or delete them in its next release.

*Coming, not enforced yet:* a CI guard that refuses such an import. Write the tests as if it were already on.

Why it matters: when the agencies tests ran without the wallet, payment_gateways and themes files in place, they failed with
595 compile errors. The right fix is to declare what the tests need in `requires` (and in `needs:` on the test), not to reach into the
`Tests/` folder of another feature.

## 3. A feature never deletes another feature's `app_features` rows

A feature removes only its own rows. The `app_features` row of another slug is not yours to purge, switch or rewrite, whatever your
`feature:remove` or your migration cleanup finds convenient.

What happened: the purge migration `2026_08_14_130100_purge_dead_app_feature_switches` (in the room_target feature) deletes the `app_features`
rows of 5 slugs: game, chat, cp, room_target and salary_transaction. Only room_target is its own. A deleted row does not mean the feature
was closed: it means the switch row of an installed feature is gone.

The fix (migration `2026_12_11_100000_restore...` of the room_target feature) puts back the rows of cp and chat
only, and only if that feature is installed. game and salary_transaction are not touched. A fresh install on a server that already has a
cp or chat row will still lose it to the shipped purge.

*Coming, not enforced yet:* a guard that fails a migration or a remove step that touches an `app_features` row of a slug other than its own.
Until it exists, review this yourself: every `DELETE`, `UPDATE` and `truncate` on `app_features` must be filtered by your own slug.

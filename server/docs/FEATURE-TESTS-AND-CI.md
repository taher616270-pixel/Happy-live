# Feature tests and CI

For a feature developer. It covers what your tests may depend on, how to read a CI result, and one rule about
the `app_features` table. The feature contract is in `docs/FEATURE-CONTRACT.md`.

## 1. Shared test tools of the base

The base ships test tools that features use: the classes in `tests/Concerns`, `tests/Support`, `tests/TestCase.php`, and the
helpers of the app kit's tests. A name in them that a feature can use is part of what the base promises.

- A shared name is never removed or renamed in one step.
- To rename one, keep the old name as an alias of the new one and mark the old one `@Deprecated`.
- The old name is deleted only when the check over all APP-GO repositories says that nothing uses it any more.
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

## 3. Proof runs and acceptance (`CI_DEP_REFS`)

`CI_DEP_REFS` is for proof runs only. It installs a feature your feature depends on from a branch of a repository in the same
APP-GO organization, instead of its `main`. Use it when two features each need the other's unmerged branch.

How to use it: set it as `env:` on both the server step and the app step of the `ci.yml` of your feature's repository, on the proof
branch. The form is `CI_DEP_REFS="<slug>=<branch>,..."`, and the branch must be in the same APP-GO repository as that feature.

```yaml
      - name: install on the base, validate, contract, signature, own tests
        env:
          CI_WITH_NEEDS: "1"
          CI_DEP_REFS: "bd=addon-bd-green-1211b"
        run: ci-feature.sh
```

- The run prints `CI-RESULT: GREEN (PROOF, NOT ACCEPTANCE: dependency from a branch)`.
- A proof run is not acceptance for signing, and nothing from it is installed on Dev.
- Acceptance is the run on `main` after the merge.

It is not a `workflow_dispatch` input and not a host variable: it only reaches the job through that `env:`. The other two guards in
this document (section 2 and section 5) are still "coming".

## 4. Reading a CI result

**`FILES RUN x/y`.** `y` is the number of test files the run was supposed to execute. `x` is how many of them were given a result by
their phpunit process (a `Tests:` line, an `OK` line, or `No tests executed` when every test of the file is in an excluded group). If
`x` is not `y` the run is red, even if every test that did run passed.

**`FILES NOT RUN`.** One line per cause, with the files it lost:
- a phpunit process was killed (for example by its time limit, exit 124) or died before it printed a summary, so its files have no result;
- a test file has whitespace in its path. It cannot be handed to a process, so it is never counted as run. Rename the file or folder.

Nothing is skipped quietly, and a skipped file never makes a run green.

**The `needs` budget.** A feature whose tests are marked `needs:<feature>` installs those features first, and its job (`CI_WITH_NEEDS`) has
its own budget:
- 60 minutes of feature time (every other run keeps 15), and 55 minutes per phpunit process, so the budget line ends the run and not a silent kill.
- The workflow job needs `timeout-minutes` of 90 or more. Under 90 the run fails at once and says why.
- The job must run on a runner with the label `appgo-ci-needs` (`runs-on: [self-hosted, appgo-ci-needs]`). A needs run on a laptop runner
  fails at once.

A run over its budget fails with `TIMEOUT`; a `CI-SLOW` line is a warning that you are near it.

Other lines worth knowing: `OK, but` (phpunit skipped or warned, nothing failed) is green with the reason printed, except when every
test was skipped, which is red. A feature whose server side runs no test of its own is red.

## 5. A feature never deletes another feature's `app_features` rows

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

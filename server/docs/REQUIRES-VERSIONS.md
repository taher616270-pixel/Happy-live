# `requires` and `conflicts` with a version

A feature writes in its `feature.json`:

- `requires: ["gifts@^1.4"]`: the gifts on the disk must be inside this constraint.
- `conflicts: ["voice_rooms@<1.5.203"]`: do not install when the installed voice_rooms is inside this constraint. `conflicts` without a constraint means any version.

The version that counts is `version` in the `feature.json` on the disk (the code that runs). The comparison is `composer/semver`, in `App\Features\RequiresVersions`.

## Where it is enforced

| Place | A new violation | A violation of the known list (`app/Features/requires-known-violations.json`) |
|---|---|---|
| `feature:install` and `feature:preflight` (the plan) | an error, before anything is written | a warning |
| `feature:upgrade` (the dry run too) | an error, before anything is written, for the feature and for the installed ones whose constraint names it | a warning |
| `feature:validate` | `requires_version_unmet` or `conflicts_version_met` | a warning |
| the boot | a report only (`FeatureRegistry::warnings()`, `appgo:watch-disk`, the card of the feature) | a report only |

The known list only gets shorter: the owner of the feature corrects the constraint (`mall@^1 || ^2`) and deletes its line in the same commit. Adding a line needs a review.

## Enforcing it at the boot

Only when the known list is empty:

1. Set `'enforce_requires_versions' => true` in `config/features.php`, in a commit of its own.
2. **Right after the deploy, run `php artisan feature:cache`.** Until then every request scans every `feature.json`: a cache made with the other value of the key is not trusted.
3. A feature whose constraint is broken leaves the boot, with the features that depend on it only. The sentence is in `feature:cache`, `appgo:watch-disk` and the features page. The application starts; it does not throw.

To go back: `'enforce_requires_versions' => false`, deploy, `php artisan feature:cache`.

## For a script that checks before an update (`feature:preflight`)

`FeatureInstaller::dependentsRequiresProblems(string $slug): array{errors, warnings}` returns the installed features whose constraint (`requires` or `conflicts`) on `$slug`
would be broken by the version on the disk of that installer (the staging tree). Call it once for every feature to update; its errors stop the update and its warnings are printed.

## `optional` with a constraint

`optional: ["x@^2"]` stops nothing: when the x on the disk is outside the constraint the feature still loads, and a warning is shown by `feature:validate` and at the boot
(`warnings()` and `appgo:watch-disk`).

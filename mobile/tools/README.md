# Running the base on its own

The app is a base plus features (each one declares itself in its own `feature.yaml`, see below). The base has to build and
pass its tests with every feature deleted, otherwise a feature cannot be removed.
This is how you check that.

```
python3 tools/apply_features.py --base-only            # analyze, test, build an APK
python3 tools/apply_features.py --base-only --no-build # skip the APK (faster)   (analyze AND tests still run)
python3 tools/apply_features.py --base-only --release  # build the release APK and print its size
python3 tools/apply_features.py --base-only --no-tests --no-build   # analyze only
```

`--no-build` skips only the APK; `--no-tests` skips only `flutter test`. They are independent: to skip both pass both.

```
python3 tools/apply_features.py --base-only --keep     # keep the temp copy to look at it
python3 tools/apply_features.py --base-only --with feature_a,feature_b   # the base plus ONLY those features (and what they hang under with `of:`)
```

The copy holds `android/` and `ios/`: the generated regions of `Info.plist`, `Runner.entitlements`, `Podfile` (permission_handler flags, from `ios_permissions:` in native.yaml) and the manifest hold the base only.
It works on a temporary copy; your tree is never touched. Needs `flutter` on the PATH.
A full run takes roughly 10 to 20 minutes depending on the machine (most of it is the APK build).

`--release` needs a signing config like any release build: `android/key.properties`
(`storeFile`, `storePassword`, `keyAlias`, `keyPassword`; the file is gitignored and is copied
into the temporary copy). For a size measurement a throwaway keystore is enough. The release
build also runs R8, so it catches proguard rules that a deleted feature took with it.

## Who uses what

```
python3 tools/apply_features.py --print-dep-usage     # every pubspec package: who imports it
python3 tools/apply_features.py --print-asset-usage   # every file under assets/: who references it
```

Both read the sources and print one line per package or asset with its class:
`one:<feature>`, `shared:<a,b>`, `base`, `mixed` (base and features), `none` / `unreferenced`
(nobody names it: dead or only used by another package), and for assets `dynamic:<owners>`
(only a run-time-built name could reach it: look by hand). An asset is referenced by a path in
a string, by the constant in `asset_manager.dart` that names it, or by a getter like
`"crown".webPImg` (an expression split over two lines counts), by a path without `assets/`
(`AssetSource('sounds/a.wav')`) or by a file the pubspec names. A name with an interpolation
(`"bg$n".webPImg`) marks every asset it could be as dynamic. After the summary, `named without a
file` lists constants and getters whose path has no file (a getter for a.png while only a.svg
exists). The last lines are a summary (files and bytes per class). Use them to decide
who must declare a package or an asset.

## Packages and assets of a feature: deps.yaml and assets.yaml

A feature declares what it needs next to its `native.yaml` (the feature is found by the `paths`
in its `feature.yaml`):

```yaml
# lib/src/features/<feature>/deps.yaml
pubspec_dependencies: |
  some_feature_kit: ^3.9.0
pubspec_overrides: |
  # the reason travels with the package
  some_plugin:
    git: {url: ..., ref: ...}
```

```yaml
# lib/src/features/<feature>/assets.yaml
assets:
  - assets/images/feature_a/    # a folder (trailing slash, not recursive) or a file
dynamic:                        # names built at run time (not visible to grep)
  - {path: assets/images/feature_a/badges/, reason: "'assets/images/feature_a/badges/$badge.png' in badge_icon.dart"}
```

`python3 tools/apply_features.py` writes them into three generated blocks of `pubspec.yaml`
(`features deps` under `dependencies:` and under `dependency_overrides:`, `features assets`
under `flutter: assets:`), sorted, text copied as it is. A feature that is switched off, or deleted
by `--base-only`, takes its lines with it; `flutter pub get` runs after the pubspec changed
(`--no-pub-get` skips it) and `pubspec.lock` is never edited by hand.

The tool refuses (and names the package or asset and the features): two features that declare
the same package differently (even if one is off), a package or asset declared by a feature and
by the base, a `dynamic` asset without a reason, an asset that is not on disk. Two features that
declare it identically share it: it stays while one of them is on. The identity assets
(`tools/brand`, `apply-identity.sh`) are outside this system.

A feature or component declares **no translation file**: the app ships none. Its Arabic (and every other language) is the
server's: `Modules/<Module>/Resources/i18n/app/ar.json` for a feature, `database/i18n/app/ar.json` for the base, and
`tools/i18n_coverage.py --server-repo <backend>` fails for a key the code looks up that has no Arabic there. A
`translations/<code>.json` that an old branch brings back is removed (with its `assets.yaml` line and the regenerated
pubspec block) by `tools/remove_app_translation_files.py`, which also adds the guard
`test/architecture/no_app_translation_files_test.dart` (it fails while one is there). The tool deletes only when git itself says
the tree is clean and that every file it deletes or edits is committed (git that cannot answer is a refusal, not a clean tree;
`--allow-dirty` skips the questions), never goes into or edits anything behind a link or a junction, and with `--accept-loss`
(drop the Arabic that only the app's files hold) first writes every such text to the file named by `--lost-json` and refuses
when it cannot (a file that exists is never overwritten). A test that needs the real Arabic
reads the server's file through `translationsOf` (`test/support/translation_files.dart`), which needs `I18N_SERVER_REPO` set to
the backend checkout, as `test/architecture/i18n_coverage_test.dart` does.

`tools/i18n_coverage.py` finds the keys the code looks up in every form lib uses (`tools/i18n_key_reads.py`): `Strings.x.tr()`; a member
that is one branch of a ternary or `??` that is translated; a variable, field, getter, return or parameter default that is translated; a
member handed to a widget or a field that translates it inside; a list, map, record, enum constant or switch arm; a `${}` of a string.
What it cannot follow is never dropped: `--unproven` lists the members that reach no translator, the keys built at run time and the
translated names that nothing in lib writes a text to, and every run prints their count. Its tests are `python -I tools/test_i18n_key_reads.py`
and `python -I tools/test_i18n_coverage.py`.

`tools/export_i18n_keys.py <empty dir>` writes the `keys.json` the server imports (`php artisan i18n:import-app-assets <dir>`) from the same
reading, so every key the coverage tool asks Arabic for is in it, and nothing else is: a read in commented-out code or in a generated file,
a `static const` that sits in a comment (the declarations are read from the text with its comments blanked, `blank_comments` of
`tools/i18n_key_reads.py`), and a member that no translator receives, are not keys. Its tests are `python -I tools/test_export_i18n_keys.py`; the last one compares the
export with the coverage reading of the real lib (about 40 seconds).

## Native needs of a feature: native.yaml

Next to its `deps.yaml` a feature may declare what the phone or the Gradle build needs from it:
`android_permissions`, `android_features`, `android_proguard`, `ios_plist` and `android_dependencies`
(Gradle lines such as `implementation 'group:artifact:1.0'`, copied into the generated region of
`android/app/build.gradle`). They are copied into generated regions of the manifest, the proguard file,
`Info.plist` and `build.gradle`; a feature that is off or deleted takes its lines with it. Native code of
a feature (a service, a channel) is a Flutter plugin under `packages/<owner>/` (the feature or component folder name) that the owner lists in `deps.yaml` / `component.yaml`; a plugin cannot sit inside `lib/` because a package root may not live in another package's `lib`.

Beyond that a native.yaml can declare `android_application` (manifest lines inside `<application>`), `android_repositories` (maven lines for `allprojects`), `android_gradle` (top-level Gradle code) `ios_background_modes`, `ios_permissions` (permission_handler flags such as `- PERMISSION_MICROPHONE`, written into the generated region of `ios/Podfile`), `ios_entitlements` (key/value lines for `ios/Runner/Runner.entitlements`) and `ios_url_types` (URL types merged into the `CFBundleURLTypes` array: `- name: x`, then `schemes:` with `- scheme` lines); `ios_plist` also takes `true`/`false`. A deps.yaml can declare `pubspec_dev_dependencies`.

## Reading the result

| Line | Meaning |
|---|---|
| `ANALYZE errors: N` | Errors in the base after the features are gone. Must be 0. |
| `imports of deleted code ...: N in M files` | The root causes: base files that still import a feature. They are listed by feature with `file:line`. Cut the import (move it behind a port in `core/`), do not move the file. |
| `tests deleted because they belong to a feature` | `test/features/<feature>/` and `test/integration/` are deleted with the features. |
| `tests deleted because they import deleted code` | Any other test that imports a deleted file. |
| `tests skipped on purpose (BASE_ONLY_SKIP)` | Architecture tests that read the whole feature set (listed in `apply_features.py` with the reason for each). |
| `TESTS passed: N, failed: K` | Every failed test is listed by file and name. Must be 0. |
| `BUILD apk --debug: OK` | The base builds an APK. With `--release` the line is `BUILD apk --release: OK`. |
| `APK size: N bytes (X MB)` | Size of the APK that was just built: what the base costs on its own. With `--release` it is the number to compare with a build of the whole app. |
| `BASE ONLY: green` / `NOT green` | The verdict; the exit code is 0 / 1. |

## Running one feature's tests fast

`python tools/test_feature.py test/features/<feature>` compiles all the feature's test files once (one `flutter test`) instead of once per file. A test that passes alone but fails batched is listed as BATCH-ONLY (exit code 1); mark its file `// test_feature: isolate` or pass `--isolate name_test.dart`. Extra `flutter test` args go after `--`.

## Where to put a test

- It tests the base (`core`, `components`, shell): `test/` or `test/core/`. It must not import a feature; use a fake or a port.
- It tests one feature, or reads that feature's source by path: `test/features/<feature>/`.
- It needs several features at once: `test/integration/`.
- It is a base test that cannot hold when the features are gone (it counts all the sheets of the app, asserts what the composed app registers, runs `git archive`): keep it where it is and tag it with the reason above it:

```dart
// reads the composed app: with every feature deleted nothing registers
test('the composed app registers exactly the banner events', () {
  ...
}, tags: ['skip-base-only']);
```

`flutter_test`'s `group()` has no `tags`; tag the tests inside it. The tag is declared in
`dart_test.yaml`, and `--base-only` runs `flutter test --exclude-tags skip-base-only`.
A normal `flutter test` still runs every tagged test, so they keep guarding the full app.
Do not use the tag to hide a test that fails because of a leaked import: fix the import.

## Declaring a feature: feature.yaml

When the `of:` parent of a feature is not in the project, the tool stops and names the missing feature.
The exception is a part that ships inside another feature's folder (`features/a/part`): it is left off and one line says so.

The files of a feature that is off stay in `lib` while its packages leave `pubspec.yaml`, so they do not analyze. `tools/feature.sh` leaves
those errors out, unless a file of the app still reaches the broken one through its imports (`--errors-that-count <analyzer output>`).

Nothing lists the features: a feature is a folder with a `feature.yaml` (the tool scans
`lib/src/features/**`), a component keeps its modules in its `component.yaml`, and
`tools/features.yaml` holds the base only (`base_components`, `base`, the base's modules).

```yaml
# lib/src/features/<folder>/feature.yaml
id: my_feature                 # the slug; unique
enabled: true                  # false drops the feature (and the components nothing else needs)
paths: [features/<folder>]     # its folders under lib/src; the longest matching path owns a file
components: [some_component]   # every lib/src/components/<id> it imports, exact
of: parent_feature             # optional: an addon, it goes with its parent
modules:                       # registered in lib/src/app_modules.dart, sorted by `order`
  - {class: MyFeatureModule, path: features/<folder>/my_feature_module.dart, order: 100}
```

`python3 tools/apply_features.py --set <id> on|off` (or `tools/feature.sh`) edits the `enabled`
line of that file. A copy with the feature folders deleted finds no feature, so a base-only
copy carries no feature name.

Three test tags, three jobs. `tools/feature.sh install` runs the architecture guards of a buyer's copy with `--exclude-tags monorepo-only`:
the ratchets (a baseline file or a table of the whole app) fail by design on a copy that holds only some of the app, and
`test/architecture/monorepo_tags_test.dart` checks, test by test, that each one is tagged. `feature.sh remove <feature>` run on the
monorepo leaves the tagged tests out too, so the ratchets do not run after a removal there (CI of the monorepo runs them all).
`feature.sh` also leaves out `look-ratchet`: the counts of how the features look, held against the versions the base came out with. They run in
the CI and never stop an install; the tests that carry the tag are written by name in `monorepo_tags_test.dart`.
`apply_features.py --base-only` leaves out `skip-base-only` instead, a different tag for a different case.

## Colours of your panel

The app carries no colour of its own, so there is nothing to fill in when you build it. The first launch asks your panel
(`GET /api/colors/v2`) behind a plain white or black screen with a loading circle (the phone's own mode, no brand, no text) and keeps the
answer on the phone; every later launch paints that answer from the first frame and refreshes it from the panel. A phone that holds no
answer yet, or a damaged one, asks before it shows anything: three tries a few seconds apart, then the same screen shows a retry icon (no
text: the language is not on the phone yet) and asks again only when it is tapped, so a server that cannot give the colours is never a loop
of requests. A kept answer that lacks a role an update added opens the app at once, that role taking the colour of its nearest role, and
the app asks your panel for the real value once, in the background.

An answer that carries colours always opens the app, even when your server sends fewer than the 58 roles of the contract (a role the app
knows and your server does not yet): each missing role takes the colour of the nearest role of the same answer (the table is
`PanelRoles.nearest` in `lib/src/core/ui/panel_colors.dart`), a look you leave out is the other look, and the log says so once. Only an
answer with no surface colour or no text colour has nothing legible to fill the rest from: it keeps the loading screen, counts as a failed
try, and is reported once (a non-fatal in Crashlytics) however many tries follow.

The status-bar tint of a push comes from the push (`android.notification.color`, your primary colour): the app names none.

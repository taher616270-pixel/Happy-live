# pag (vendored)

Tencent's official libpag Flutter plugin, vendored so the app builds on Dart 3 /
Gradle 8 / the Flutter embedding v2.

| | |
|---|---|
| Source | https://github.com/libpag/pag-flutter |
| Pinned | tag `v1.0.9+4` (commit `9224418a04fe2b2755ccc68cd77b82797fbd0248`) |
| Native | Android `com.tencent.tav:libpag:4.3.68` (Maven Central), iOS CocoaPods `libpag` |
| License | Apache-2.0 (`LICENSE`, includes Tencent's third-party notice list) |
| Local changes | `PATCHES.md` |

pub.dev only has 1.0.7 (`sdk <3.0.0`), which pub refuses on Dart 3, hence the
vendoring. `README.upstream.md` is the unmodified upstream README.

The app never imports this package directly: use `lib/src/features/pag/`
(`PagView`, `PagSource`, `PagFeature`). The feature is off unless built with
`--dart-define=FEATURE_PAG=true`.

`assets/sample.pag` is `example/data/dance.pag` from the upstream repo, used only
to prove rendering. No keys or licences are involved: libpag is free to use.

ABIs: the Android native libs ship for arm64-v8a, armeabi-v7a and x86_64 (the
emulator). iOS is vendored but has not been built (no Mac).

Attribution for the licences screen: "libpag, Copyright (C) 2016-present Tencent,
Apache License 2.0".

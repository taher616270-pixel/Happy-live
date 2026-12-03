# Changes against upstream `v1.0.9+4`

1. `pubspec.yaml`: sdk constraint `<3.0.0` -> `<4.0.0`; removed the `ohos` platform;
   declared `assets/sample.pag`.
2. `android/build.gradle`: removed `jcenter()` and the AGP 4.1.0 buildscript
   classpath; added `namespace`, `compileSdk 35`, `minSdk 21`, Java/Kotlin 1.8,
   `consumerProguardFiles`.
3. `android/src/main/java/.../FlutterPagPlugin.java`: removed `registerWith` and
   the `PluginRegistry.Registrar` / `FlutterNativeView` imports (embedding v1,
   deleted from Flutter).
4. `android/proguard-rules.pro` (new): `-keep class org.libpag.** { *; }` and the
   plugin package. libpag's native code finds Java classes by name through JNI
   (`org.libpag.TraceImage`); without the rule R8 strips them and the app dies in
   `PAGLayer.<clinit>` with `ClassNotFoundException`.
5. Dropped from the vendored copy: `example/`, `ohos/`, `.idea`, wrapper files.
6. `lib/pag.dart`: new `onError` callback on `PAGView` (all three constructors),
   called from the `catch` of `newTexture()`. Upstream only printed the error and
   left a blank widget, so the app could not fall back.
7. `FlutterPagPlugin.java` / `DataLoadHelper.kt`: the disk cache opens lazily on
   the first network load (not when the engine attaches), and a non-`https://`
   url is refused with error -1100.

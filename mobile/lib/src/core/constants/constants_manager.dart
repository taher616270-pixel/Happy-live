import 'package:general/src/core/index.dart';

class ConstantsManager {
  const ConstantsManager._();

  /// `loading_animation_url` of the panel: empty keeps the plain spinner.
  static String loadingAnimationUrl = '';

  /// The build's real versionCode, read automatically in main() from PackageInfo.buildNumber.
  /// It is what is sent to the server for the force-update check, so the code number and the build number cannot drift.
  static int appVersionCode = 0;

  /// The build's real versionName (e.g. "1.0.17"), read automatically in main() from PackageInfo.version.
  /// Sent to the server as version_name for display in the admin only; internal comparison stays on appVersionCode.
  /// The default is the current versionName as a safe fallback if reading fails.
  static String appVersionName = '';

  /// The displayed app name, read automatically in main() from PackageInfo.appName
  /// (native source: android:label / CFBundleDisplayName). Used as the app title
  /// instead of a fixed text, so it works on any flavor with no hard-code. A safe fallback if reading fails.
  ///
  /// The live value comes from the native app label (per flavor); this is only
  /// a neutral fallback that pins no brand, settable per build:
  ///   flutter build ... --dart-define=APP_BRAND_NAME=<Brand>
  static String appDisplayName =
      const String.fromEnvironment('APP_BRAND_NAME', defaultValue: 'App');
  static String devicePlatform = '';

  static String appURL = '';
  static bool isOptionalUpdate = true;

  static String defaultScreen = '';

  static final ValueNotifier<int> bodyThemeNotifier = ValueNotifier(0);

  /// Bumped whenever admin colors are (re)applied into [ColorManager] so any
  /// already-mounted widget reading the color statics can rebuild immediately
  /// instead of waiting for a later launch.
  static final ValueNotifier<int> colorsNotifier = ValueNotifier(0);
}

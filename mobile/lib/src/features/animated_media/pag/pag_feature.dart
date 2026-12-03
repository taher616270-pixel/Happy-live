import 'package:general/src/core/utils/methods.dart';

/// Switch for the `features.pag` feature. ON in a normal build (the owner
/// uploads mic waves in PAG); `--dart-define=FEATURE_PAG=false` builds without
/// it, and then every `.pag` product animation draws its fallback and says so
/// in the log.
class PagFeature {
  PagFeature._();

  static const String key = 'features.pag';

  static const bool _compiledIn =
      bool.fromEnvironment('FEATURE_PAG', defaultValue: true);

  static bool? _override;

  static bool get enabled => _override ?? _compiledIn;

  /// Forces the switch (the panel settings call, tests).
  static void setEnabled(bool value) => _override = value;

  static void clearOverride() => _override = null;

  /// Where the "PAG fell back" lines go; tests swap it to read them.
  static void Function(String message) logger =
      (message) => Methods.printLog(message);
}

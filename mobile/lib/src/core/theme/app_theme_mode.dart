import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/index.dart';

/// What the user picked for the app's look.
enum ThemeChoice {
  /// Follow the device (the default until the user picks).
  system,
  light,
  dark,
}

/// The point a theme says what the app draws by default when the user never picked (`themes.mode`): `light` makes [ThemeChoice.system] read light on any
/// device (a theme made in a light design); a pick of the user is still the user's. Any other answer, or none, follows the device.
const String themesModePoint = 'themes.mode';
const String themesModeLight = 'light';

/// The one place that says whether the app is drawn light or dark right now.
///
/// The answer is the user's choice, or the device's setting while the choice is
/// [ThemeChoice.system]. The colours come from [ColorManager.palette], which asks
/// [brightness]; nothing else decides. The choice is kept in Hive.
class AppThemeMode {
  AppThemeMode._();

  static final _Observer _observer = _Observer();
  static bool _ready = false;
  static bool _listensToLooks = false;
  static bool _looksSeen = false;
  static bool _kept = false;
  static bool _persist = false;

  /// Whether the theme says light: the look chosen once any has arrived, else what the phone kept from the last start (the first screen of a start is drawn before the
  /// config answer, so it reads the kept one).
  static bool get _lightByTheme => _looksSeen ? Look.idOf(themesModePoint) == themesModeLight : _kept;

  static void _listen() {
    if (_listensToLooks) return;
    _listensToLooks = true;
    Look.changes.addListener(() {
      _looksSeen = true;
      final light = Look.idOf(themesModePoint) == themesModeLight;
      if (_persist && light != _kept) {
        HiveManager().saveData<bool>(KeysManager.USER_BOX, KeysManager.THEME_LIGHT_DEFAULT_KEY, light);
      }
      _kept = light;
      ConstantsManager.colorsNotifier.value++;
    });
  }
  static ThemeChoice _choice = ThemeChoice.system;

  /// What the user picked ([ThemeChoice.system] when they never did).
  static ThemeChoice get choice => _choice;

  /// Light or dark, once [initialise] has run; null before it (unit tests that never
  /// start the app), where [ColorManager.palette] keeps the palette's own rule.
  static Brightness? get brightness {
    if (!_ready) return null;
    if (_sceneSheets > 0) return Brightness.dark;
    switch (_choice) {
      case ThemeChoice.light:
        return Brightness.light;
      case ThemeChoice.dark:
        return Brightness.dark;
      case ThemeChoice.system:
        if (_lightByTheme) return Brightness.light;
        return WidgetsBinding.instance.platformDispatcher.platformBrightness;
    }
  }

  static int _sceneSheets = 0;

  /// A sheet over a scene is open: the roles read the dark look until it closes, so the content a feature draws with them reads on the sheet's dark
  /// surface, and the app draws again once at each end.
  static void sceneSheetOpened() {
    _sceneSheets++;
    ConstantsManager.colorsNotifier.value++;
  }

  static void sceneSheetClosed() {
    if (_sceneSheets > 0) _sceneSheets--;
    ConstantsManager.colorsNotifier.value++;
  }

  static bool get isDark => brightness == Brightness.dark;

  static ThemeMode get themeMode =>
      isDark ? ThemeMode.dark : ThemeMode.light;

  /// Before the first frame, after the Hive boxes are open.
  static Future<void> initialise() async {
    final stored = HiveManager()
        .getData<String>(KeysManager.USER_BOX, KeysManager.THEME_CHOICE_KEY);
    _choice = _parse(stored);
    _ready = true;
    _kept = HiveManager().getData<bool>(KeysManager.USER_BOX, KeysManager.THEME_LIGHT_DEFAULT_KEY) ?? false;
    _persist = true;
    _listen();
    WidgetsBinding.instance.removeObserver(_observer);
    WidgetsBinding.instance.addObserver(_observer);
  }

  /// The only writer: keeps the choice and repaints the app.
  static Future<void> setChoice(ThemeChoice choice) async {
    _choice = choice;
    _ready = true;
    await HiveManager()
        .saveData<String>(KeysManager.USER_BOX, KeysManager.THEME_CHOICE_KEY, choice.name);
    ConstantsManager.colorsNotifier.value++;
  }

  static ThemeChoice _parse(String? raw) => ThemeChoice.values.firstWhere(
        (c) => c.name == raw,
        orElse: () => ThemeChoice.system,
      );

  @visibleForTesting
  static void setForTest(ThemeChoice? choice) {
    _ready = choice != null;
    _choice = choice ?? ThemeChoice.system;
    _sceneSheets = 0;
    _looksSeen = false;
    _kept = false;
    _persist = false;
    _listen();
  }
}

/// The device switching light/dark while the app is open and following it.
class _Observer with WidgetsBindingObserver {
  @override
  void didChangePlatformBrightness() {
    if (AppThemeMode.choice == ThemeChoice.system) {
      ConstantsManager.colorsNotifier.value++;
    }
  }
}

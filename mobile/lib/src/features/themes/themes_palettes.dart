import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/theme/app_theme_mode.dart' show themesModeLight, themesModePoint;
import 'package:general/src/features/themes/palettes/asri_palette.dart';
import 'package:general/src/features/themes/palettes/mico_palette.dart';
import 'package:general/src/features/themes/palettes/naqi_palette.dart';
import 'package:general/src/features/themes/palettes/nuo_palette.dart';
import 'package:general/src/features/themes/palettes/snapy_palette.dart';
import 'package:general/src/features/themes/palettes/zujaji_palette.dart';

/// The ids the server declares for [themesPalettePoint] besides `classic`.
const String themePaletteNuo = 'nuo';
const String themePaletteSnapy = 'snapy';
const String themePaletteMico = 'mico';
const String themePaletteNaqi = 'naqi';
const String themePaletteAsri = 'asri';
const String themePaletteZujaji = 'zujaji';

/// Puts the fixed palettes of the gift themes into the base's look registry. Idempotent: a logout re-registers the modules.
void registerThemePalettes() {
  lookRegistry
    ..register(const LookRegistration<ThemePalette>(point: themesPalettePoint, look: themePaletteNuo, value: nuoPalette))
    ..register(const LookRegistration<ThemePalette>(point: themesPalettePoint, look: themePaletteSnapy, value: snapyPalette))
    ..register(const LookRegistration<ThemePalette>(point: themesPalettePoint, look: themePaletteMico, value: micoPalette))
    ..register(const LookRegistration<ThemePalette>(point: themesPalettePoint, look: themePaletteNaqi, value: naqiPalette))
    ..register(const LookRegistration<ThemePalette>(point: themesPalettePoint, look: themePaletteAsri, value: asriPalette))
    ..register(const LookRegistration<ThemePalette>(point: themesPalettePoint, look: themePaletteZujaji, value: zujajiPalette))
    // the look `light` of `themes.mode`: the app reads it by its id (AppThemeMode), the value only says it is on
    ..register(const LookRegistration<bool>(point: themesModePoint, look: themesModeLight, value: true));
}

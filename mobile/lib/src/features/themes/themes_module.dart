import 'package:general/src/components/list_layout/list_layout.dart';
import 'package:flutter/widgets.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/features/themes/shell/gradient_welcome_spec.dart';
import 'package:general/src/features/themes/shell/shell_looks.dart';
import 'package:general/src/features/themes/themes_looks_sync.dart';
import 'package:general/src/features/themes/themes_sheet_scene.dart';
import 'package:general/src/features/themes/themes_header_art.dart';
import 'package:general/src/features/themes/themes_nav_art.dart';
import 'package:general/src/features/themes/themes_palettes.dart';

/// The themes feature: it reads the active theme of the config answer (`theme.looks`, a look per page) into the base's choice of looks
/// ([ThemesLooksSync]) and registers the looks of the app's own pages (welcome, shell) and the fixed palettes of the gift themes. Every page is drawn by the feature that owns it;
/// with no theme on, or the server's `themes` switch closed, every page draws its classic look. Removing the folder leaves the same.
class ThemesModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    ListLayout.listen();
    ThemesLooksSync.listen();
    registerWelcomeLooks();
    registerShellLooks();
    registerSheetSceneLooks();
    registerThemePalettes();
    registerThemeNavArt();
    registerThemeHeaderArt();
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

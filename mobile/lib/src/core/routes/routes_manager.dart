import 'package:general/src/app_modules.dart';
import 'package:easy_localization/easy_localization.dart' hide TextDirection;
import 'package:flutter/material.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/core/ui/app_empty_state.dart';
import 'package:general/src/core/ui/app_scaffold.dart';

export 'package:general/src/core/routes/routes.dart';

class RouteGenerator {

  static Route<dynamic>? onGenerateRoute(RouteSettings settings) {
    // A web URL is never a route name. It reaches here only when the platform
    // hands an opened link to the Navigator as the initial route (it outranks
    // MaterialApp.initialRoute); the link itself is delivered separately by
    // DynamicLinkHandler once the layout shell mounts, so the app just boots.
    final name = settings.name;
    if (name != null &&
        (name.startsWith('http://') || name.startsWith('https://'))) {
      return onGenerateRoute(const RouteSettings(name: Routes.splash));
    }

    for (final module in appModules) {
      final route = module.generateRoute(settings);
      if (route != null) return route;
    }
    return MaterialPageRoute(
      settings: settings,
      builder: (_) => AppScaffold(
        title: StringManager.notFoundPage.tr(),
        body: const AppEmptyState(
          icon: Icons.search_off_rounded,
          title: StringManager.notFoundPage,
        ),
      ),
    );
  }
}

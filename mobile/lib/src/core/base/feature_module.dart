import 'package:flutter/widgets.dart';
import 'package:get_it/get_it.dart';

/// Contract a feature implements to plug itself into the app's composition
/// root without core knowing the feature exists. `core`'s DI service and
/// router hold a list of these (assembled in `lib/src/app_modules.dart`,
/// outside `core`) and call through the interface only.
abstract class FeatureModule {
  void registerDependencies(GetIt di);

  Route<dynamic>? generateRoute(RouteSettings settings);
}

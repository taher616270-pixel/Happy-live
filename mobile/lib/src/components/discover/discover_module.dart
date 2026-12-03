import 'package:flutter/material.dart';
import 'package:general/src/components/discover/discover_view_body.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/components/discover/discover_strings.dart';

/// Registers the home's Discover tab; closing `discover` on the server removes it.
class DiscoverModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    homeTabs.register(HomeTabEntry(
      id: 'discover',
      order: 20,
      feature: 'discover',
      titleKey: DiscoverStrings.discover,
      body: (context, args) => const DiscoverViewBody(),
    ));
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

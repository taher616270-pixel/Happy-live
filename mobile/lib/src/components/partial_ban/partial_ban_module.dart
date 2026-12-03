import 'package:general/src/components/partial_ban/partial_ban.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/services/ban_service.dart';
import 'package:get_it/get_it.dart';

/// Hands the base's ban service the partial bans it does not act on itself.
class PartialBanModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    BanService.partialBan = PartialBan.handler;
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

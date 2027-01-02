import 'package:flutter/material.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/features/agency/api.dart';
import 'package:general/src/features/targets/data/unit_target_stats_model.dart';
import 'package:general/src/features/targets/view/unit_target_stats_card.dart';
import 'package:get_it/get_it.dart';

/// Id of the unit target card in the host center.
const String unitTargetCardId = 'unit_target_card';

final InternalSlot<AgencyTargetCardBuilder> unitTargetCard = InternalSlot<AgencyTargetCardBuilder>(
  id: unitTargetCardId,
  order: 10,
  feature: 'targets',
  requires: const ['agency'],
  builder: (context, report) {
    final stats = UnitTargetStatsModel.fromJson(report.unitTarget);
    return stats == null ? null : UnitTargetStatsCard(stats: stats);
  },
);

/// The unit target system (slug `targets`, an addon of `agency`): the host center's statistics card that replaces the tier ladder
/// card when the server runs the unit system. Without it the host center keeps the tier card.
class TargetsModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    agencyHostTargetCardSlot.register(unitTargetCard);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

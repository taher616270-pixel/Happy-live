library levels_api;

import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/features/levels/domain/level_badges_entity.dart';

/// One extra tab of the levels screen. The screen draws the wealth and charm
/// tabs itself; an addon (the charge level) adds its own through
/// [levelTabSlot]. With no addon the screen shows just its two tabs.
class LevelTab {
  const LevelTab({required this.titleKey, required this.build});

  /// Translation key of the tab title; the screen translates it.
  final String titleKey;

  /// The tab body, given the badge lists the screen already loaded (the addon
  /// picks its own list, e.g. `badges.charge`).
  final Widget Function(BuildContext context, BadgesEntity badges) build;
}

/// Tabs added by addons (the entry id): `charge`.
final levelTabSlot = InternalSlotPlace<LevelTab>(
  'levels.tab',
  parent: 'levels',
);

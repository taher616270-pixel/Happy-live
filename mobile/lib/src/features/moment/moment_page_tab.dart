import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// A tab of the moments page beside the moments themselves (the "Online"
/// users tab today). The moments feature owns the page and its first tab;
/// whoever has something to show there (the games feature's meet page)
/// registers a tab and the page draws as many tabs as are open.
class MomentPageTab implements SlotEntry {
  const MomentPageTab({
    required this.id,
    required this.order,
    required this.labelKey,
    required this.pageBuilder,
    this.onEntered,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// Translation key of the tab title; the page translates it.
  final String labelKey;
  final WidgetBuilder pageBuilder;

  /// Runs each time the tab is opened (load its data if it has none yet).
  final VoidCallback? onEntered;
}

final SlotRegistry<MomentPageTab> momentPageTabs =
    SlotRegistry<MomentPageTab>('moment.page_tab');

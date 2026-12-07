import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/core/ui/feature_pending.dart';

/// One tab of the bottom navigation. The shell (layout, and the theme bars) draws
/// whatever features registered, in [order], and knows none of them by name: the
/// profile tab belongs to the base, every other tab (any feature's
/// screen) is registered by the feature that owns it. A feature Happy Live has
/// not connected keeps its tab and opens a local pending page.
///
/// [isAvailable] is the server/user switch (a panel switch, a user
/// permission): checked every time
/// the bar is built, so a tab can open its pending page when the panel flips it. Two tabs
/// may compete for one place (two features) by giving each an [isAvailable]
/// that excludes the other.
class NavTab implements SlotEntry {
  const NavTab({
    required this.id,
    required this.order,
    required this.labelKey,
    this.labelOf,
    required this.pageBuilder,
    required this.iconBuilder,
    this.feature,
    this.isAvailable,
    this.onEntered,
    this.onLeft,
    this.onReselected,
    this.unread,
    this.defaultScreenKey,
    this.hidesOverlayStrips = false,
    this.prominent = false,
  });

  /// Keeps the TGParty destination visible when Happy Live has not enabled its
  /// feature. The replacement is purely local: no data load or enter callback
  /// from the unavailable feature runs.
  NavTab withFeaturePendingFallback({int? appBuild}) {
    final featureClosed = feature != null && !AppFeatures.isEnabled(feature!, appBuild: appBuild);
    final unavailable = isAvailable != null && !isAvailable!();
    if (!featureClosed && !unavailable) return this;
    return NavTab(
      id: id,
      order: order,
      labelKey: labelKey,
      labelOf: labelOf,
      pageBuilder: (_) => const FeaturePendingPage(),
      iconBuilder: iconBuilder,
      defaultScreenKey: defaultScreenKey,
      hidesOverlayStrips: hidesOverlayStrips,
      prominent: prominent,
    );
  }

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// Translation key; the shell translates it.
  final String labelKey;

  /// A label that follows the chosen look of the tab's own feature (read each time the bar is built); null means [labelKey].
  final String Function()? labelOf;

  /// The translation key the bar draws now.
  String get drawnLabelKey => labelOf?.call() ?? labelKey;

  /// The page the tab shows. Kept alive by the shell's page storage.
  final WidgetBuilder pageBuilder;

  /// The icon for the selected / unselected state.
  final Widget Function(BuildContext context, {required bool active}) iconBuilder;

  /// Null means always available (when the feature is open).
  final bool Function()? isAvailable;

  /// The tab became the current one (start loading its data).
  final VoidCallback? onEntered;

  /// The user moved away from it (pause playback).
  final VoidCallback? onLeft;

  /// The tab was tapped while already current (e.g. open a create flow).
  final VoidCallback? onReselected;

  /// Unread count drawn on the icon; null or 0 draws nothing.
  final ValueListenable<int>? unread;

  /// The panel's `default_screen` value that opens this tab, when it is not
  /// the tab's [id] (the panel may use a different word).
  final String? defaultScreenKey;

  /// A full-screen surface that keeps the app-wide banners away
  /// while it is the current tab.
  final bool hidesOverlayStrips;

  /// The tab a bar that raises one tab into its middle raises (the floating bar). A bar that does not raise any draws it as the rest.
  final bool prominent;

  /// The same tab named by another translation key (a shell look that calls the page by its own name); everything else of the tab is kept.
  NavTab withLabel(String key) => NavTab(
        id: id,
        order: order,
        labelKey: key,
        pageBuilder: pageBuilder,
        iconBuilder: iconBuilder,
        feature: feature,
        isAvailable: isAvailable,
        onEntered: onEntered,
        onLeft: onLeft,
        onReselected: onReselected,
        unread: unread,
        defaultScreenKey: defaultScreenKey,
        hidesOverlayStrips: hidesOverlayStrips,
        prominent: prominent,
      );

  /// The same tab drawn with another icon (a shell look that has its own picture for it); everything else of the tab is kept.
  NavTab withIcon(Widget Function(BuildContext context, {required bool active}) builder, {bool? prominent}) => NavTab(
        id: id,
        order: order,
        labelKey: labelKey,
        labelOf: labelOf,
        pageBuilder: pageBuilder,
        iconBuilder: builder,
        feature: feature,
        isAvailable: isAvailable,
        onEntered: onEntered,
        onLeft: onLeft,
        onReselected: onReselected,
        unread: unread,
        defaultScreenKey: defaultScreenKey,
        hidesOverlayStrips: hidesOverlayStrips,
        prominent: prominent ?? this.prominent,
      );
}

/// The tab the base owns; every shell has it. The first tab of a bar (lowest
/// order) is where the app opens and where the back button returns to.
const String profileNavTabId = 'profile';

final SlotRegistry<NavTab> navTabs = SlotRegistry<NavTab>('nav.tab');

/// Every registered tab stays reachable. A closed or unavailable feature opens
/// the local pending page instead of disappearing or calling Happy Live.
List<NavTab> visibleNavTabs({int? appBuild}) {
  final tabs = navTabs.all
      .map((tab) => tab.withFeaturePendingFallback(appBuild: appBuild))
      .toList()
    ..sort((a, b) {
      final byOrder = a.order.compareTo(b.order);
      return byOrder != 0 ? byOrder : a.id.compareTo(b.id);
    });
  return List.unmodifiable(tabs);
}

/// Position of the tab with [id] in the visible bar, or -1.
int navTabIndexOf(String id, {int? appBuild}) =>
    visibleNavTabs(appBuild: appBuild).indexWhere((t) => t.id == id);

/// The tab the app opens on, over the tabs a shell actually shows ([tabs]). [wanted] is
/// the panel's `default_screen`: it matches a tab's id or its
/// [NavTab.defaultScreenKey]; anything else (an unknown key, empty) is
/// the first tab of the bar.
int navStartIndexIn(List<NavTab> tabs, String? wanted) {
  final i = wanted == null
      ? -1
      : tabs.indexWhere((t) => t.id == wanted || t.defaultScreenKey == wanted);
  return i >= 0 ? i : 0;
}

/// The registered tab with [id] (open or not), or null.
NavTab? navTabById(String? id) {
  if (id == null) return null;
  for (final t in navTabs.all) {
    if (t.id == id) return t;
  }
  return null;
}

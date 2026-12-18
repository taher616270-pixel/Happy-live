import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/home_screen.dart';
import 'package:general/src/core/base/nav_tab.dart';

/// What a shell look draws for a tab's icon in one state; null leaves that state to the tab.
typedef NavTabIconOverride = Widget? Function(BuildContext context, {required bool active});

/// Which bottom-nav tab is current, and the one place that runs the tabs'
/// enter / leave / reselect hooks. Every shell (the default `LayoutPage` and
/// any a UI variant supplies) holds one; none knows any tab by name beyond the
/// base's own profile tab.
class NavTabShell {
  NavTabShell({this.hidden = const {}, this.extra = const [], this.icons = const {}, this.labels = const {}});

  /// Tab ids this shell leaves out of its bar (a look that draws one of the
  /// tabs elsewhere). The shell look can change while the shell is open.
  Set<String> hidden;

  /// Tabs the shell look adds to its bar (a tab no feature registers on its own, made by the look from tabs of other features), placed by
  /// [NavTab.order] among the registered ones.
  List<NavTab> extra;

  /// The shell look's own icon for a tab, by tab id: it answers null for a state it leaves to the tab (the reels tab keeps its "+").
  Map<String, NavTabIconOverride> icons;

  /// The shell look's own name for a tab, by tab id: a translation key (a look can call a tab by another name).
  Map<String, String> labels;

  String? _activeId;

  /// The current tab's id; null before [start].
  String? get activeId => _activeId;

  /// The tabs of this shell's bar now, in order.
  List<NavTab> get tabs {
    final bar = [...visibleNavTabs().where((t) => !hidden.contains(t.id)), ...extra.where((t) => (t.feature == null || AppFeatures.isEnabled(t.feature!)) && (t.isAvailable == null || t.isAvailable!()))];
    // a stable sort: tabs of one order keep the order they were added in
    final indexed = bar.asMap().entries.toList()..sort((a, b) => a.value.order != b.value.order ? a.value.order.compareTo(b.value.order) : a.key.compareTo(b.key));
    return List.unmodifiable(indexed.map((e) => _drawn(e.value)));
  }

  NavTab _drawn(NavTab tab) {
    final named = labels[tab.id] == null ? tab : tab.withLabel(labels[tab.id]!);
    final own = icons[tab.id];
    if (own == null) return named;
    // a look with its own picture for the tab draws it as every other tab: the raised pill is not drawn
    return named.withIcon((context, {required bool active}) => own(context, active: active) ?? tab.iconBuilder(context, active: active), prominent: false);
  }

  NavTab? _byId(String? id) {
    for (final t in extra) {
      if (t.id == id) return t;
    }
    return navTabById(id);
  }

  /// Opens the tab the panel's home choice names (`home_screen`, else the old `default_screen`; the first tab when neither is in the
  /// bar) and enters it.
  NavTab start(String? defaultScreen) {
    final bar = tabs;
    final tab = bar[homeStartIndexIn(bar, defaultScreen)];
    _activeId = tab.id;
    tab.onEntered?.call();
    return tab;
  }

  /// Place of the current tab in [bar]. A current tab that left the bar (the
  /// panel switched it off) reads as the first tab until the shell moves there.
  int indexIn(List<NavTab> bar) {
    final i = bar.indexWhere((t) => t.id == _activeId);
    return i >= 0 ? i : navStartIndexIn(bar, null);
  }

  /// The user tapped [tab]. True when the shell must show another tab; a tap
  /// on the current tab runs its reselect hook instead.
  bool tap(NavTab tab) {
    if (tab.id == _activeId) {
      tab.onReselected?.call();
      return false;
    }
    return moveTo(tab.id);
  }

  /// Makes [id] current: leaves the old tab, enters the new one, once. False
  /// when it already is current or no such tab is registered.
  bool moveTo(String? id) {
    if (id == null || id == _activeId) return false;
    final next = _byId(id);
    if (next == null) return false;
    _byId(_activeId)?.onLeft?.call();
    _activeId = id;
    next.onEntered?.call();
    return true;
  }

  /// The id of the tab the back button returns to: the first of the bar.
  String? get firstId {
    final bar = tabs;
    return bar.isEmpty ? null : bar.first.id;
  }

  /// The back button. True when the app may close (the first tab is already
  /// current); otherwise it moves to the first tab.
  bool back() {
    final first = firstId;
    if (first == null || _activeId == first) return true;
    moveTo(first);
    return false;
  }
}

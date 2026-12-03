import 'package:general/src/features/mall/bag_config.dart';
import 'package:general/src/features/mall/bag_types.dart';
import 'package:general/src/features/mall/mall_strings.dart';
import 'package:general/src/features/mall/store_kinds.dart';

/// The one definition of the store / bag tabs. The mall page, the bag page,
/// both tab bars, the bloc loaders and the use / take-off codes all read this
/// list, so a new tab is one entry here (plus its strings), not an edit in four
/// places that have to agree on an index.
///
/// The order is the order of the tabs on screen.
enum StoreTab {
  bubble(
    type: MallOrBagType.bubble,
    wareType: 5,
    bagSelectIndex: 0,
    takeOffCode: '2',
    label: MallStrings.bubble,
    emptyTitle: MallStrings.titleEmptyBubbles,
    emptySub: MallStrings.subEmptyBubbles,
  ),
  frame(
    type: MallOrBagType.frame,
    wareType: 4,
    bagSelectIndex: 1,
    takeOffCode: '1',
    label: MallStrings.frames,
    emptyTitle: MallStrings.titleEmptyFrame,
    emptySub: MallStrings.subEmptyFrame,
  ),
  intro(
    type: MallOrBagType.intro,
    wareType: 6,
    bagSelectIndex: 2,
    takeOffCode: '3',
    label: MallStrings.entries,
    emptyTitle: MallStrings.titleEmptyCar,
    emptySub: MallStrings.subEmptyCar,
  ),
  profileFrame(
    type: MallOrBagType.profileFrame,
    wareType: 28,
    bagSelectIndex: 3,
    takeOffCode: '28',
    label: MallStrings.profileFrame,
    emptyTitle: MallStrings.tittleEmptyProfileFrame,
    emptySub: MallStrings.subTittleEmptyProfileFrame,
  ),
  wabble(
    type: MallOrBagType.wabble,
    wareType: 12,
    bagSelectIndex: 4,
    // The wabble has no dress column: takeOff names it by its pack type and
    // needs the pack id (PackController::takeOffInput).
    takeOffCode: '12',
    label: MallStrings.wabble,
    emptyTitle: MallStrings.titleEmptyWabble,
    emptySub: MallStrings.subEmptyWabble,
  );

  const StoreTab({
    required this.type,
    required this.wareType,
    required this.bagSelectIndex,
    required this.takeOffCode,
    required this.label,
    required this.emptyTitle,
    required this.emptySub,
  });

  final MallOrBagType type;

  /// `GET mall/wares?type=` and `GET .../bag?type=` for this tab.
  final int wareType;

  /// The `SelectBagItemEvent.type` of this tab.
  final int bagSelectIndex;

  /// The `type` the use / take-off calls send.
  final String takeOffCode;

  final String label;
  final String emptyTitle;
  final String emptySub;

  /// The built-in tabs the store shows, in the panel's order with the stopped kinds left out (see [StoreShelf.shown], which also lists
  /// the kinds features registered). Without the panel's list (an old server) it is the built-in order above. If every kind is stopped
  /// the full list stays rather than an empty tab bar.
  static List<StoreTab> get shown {
    final tabs = StoreShelf._ordered()
        .where((e) => e.enabled && e.shelf.tab != null)
        .map((e) => e.shelf.tab!)
        .toList();
    return tabs.isEmpty ? values : tabs;
  }

  /// The tabs of the BAG: [shown] plus every stopped kind the user still has
  /// items of ([owned]), in the panel's order. A stopped kind's tab stays
  /// until its last item expires (owner decision on #739).
  static List<StoreTab> shownInBag(Set<StoreTab> owned) {
    final tabs =
        StoreShelf._ordered()
            .where((e) => e.shelf.tab != null && (e.enabled || owned.contains(e.shelf.tab)))
            .map((e) => e.shelf.tab!)
            .toList();
    return tabs.isEmpty ? values : tabs;
  }

  /// The stopped kinds: the bag has to look at what the user owns of them.
  static List<StoreTab> get stopped =>
      values.where((t) => !shown.contains(t)).toList();

  static StoreTab of(MallOrBagType type) =>
      values.firstWhere((t) => t.type == type);

  static StoreTab? byWareType(int wareType) {
    for (final t in values) {
      if (t.wareType == wareType) return t;
    }
    return null;
  }
}

/// One tab of the store page: a built-in [StoreTab], or a kind a feature registered in [StoreKinds] (it names itself: the store knows no
/// feature by name). The store keys everything by [wareType].
class StoreShelf {
  const StoreShelf({
    required this.wareType,
    required this.type,
    required this.label,
    required this.emptyTitle,
    required this.emptySub,
    this.tab,
  });

  final int wareType;
  final MallOrBagType type;
  final String label;
  final String emptyTitle;
  final String emptySub;

  /// The built-in tab; null for a registered kind.
  final StoreTab? tab;

  factory StoreShelf.ofTab(StoreTab tab) => StoreShelf(
        wareType: tab.wareType,
        type: tab.type,
        label: tab.label,
        emptyTitle: tab.emptyTitle,
        emptySub: tab.emptySub,
        tab: tab,
      );

  factory StoreShelf.ofKind(StoreKind kind) => StoreShelf(
        wareType: kind.wareType,
        type: MallOrBagType.kind,
        label: kind.label,
        emptyTitle: kind.emptyTitle,
        emptySub: kind.emptySub,
      );

  /// The tabs of the store page in the panel's order (`/admin/store-types`), the stopped kinds left out; a kind the panel does not list
  /// is open and goes last, like the server treats it. If every kind is stopped the page keeps the full list (the server refuses to
  /// list them, so the page shows its error state).
  static List<StoreShelf> get shown {
    final all = _ordered();
    final open = all.where((e) => e.enabled).map((e) => e.shelf).toList();
    return open.isEmpty ? [for (final e in all) e.shelf] : open;
  }

  static List<({StoreShelf shelf, bool enabled})> _ordered() {
    // Equal `order` keeps the server's position (List.sort is not stable).
    final configured = [
      for (final (i, row) in storeTypeRows.indexed) (i: i, row: row),
    ]..sort((a, b) {
      final byOrder = a.row.order.compareTo(b.row.order);
      return byOrder != 0 ? byOrder : a.i.compareTo(b.i);
    });
    final out = <({StoreShelf shelf, bool enabled})>[];
    final seen = <int>{};
    for (final (:row, i: _) in configured) {
      final shelf = _of(row.type);
      if (shelf == null || !seen.add(shelf.wareType)) continue;
      out.add((shelf: shelf, enabled: row.enabled));
    }
    for (final tab in StoreTab.values) {
      if (seen.add(tab.wareType)) out.add((shelf: StoreShelf.ofTab(tab), enabled: true));
    }
    for (final kind in StoreKinds.all) {
      if (seen.add(kind.wareType)) out.add((shelf: StoreShelf.ofKind(kind), enabled: true));
    }
    return out;
  }

  static StoreShelf? _of(int wareType) {
    final tab = StoreTab.byWareType(wareType);
    if (tab != null) return StoreShelf.ofTab(tab);
    final kind = StoreKinds.of(wareType);
    return kind == null ? null : StoreShelf.ofKind(kind);
  }
}

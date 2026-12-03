import 'package:general/src/features/mall/bag_types.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';

/// How a store tab shows its list. The store builds the plain grid for every kind; a kind whose feature has its own rules (a category strip over
/// the grid, a held value greyed out, a cell that draws its value itself) registers a [StoreKind] from its module and the
/// store asks by ware type, never by name. Nothing registered = a plain kind.
class StoreKindTab {
  const StoreKindTab({
    required this.state,
    required this.bloc,
    required this.grid,
    required this.pages,
  });

  final GetDataMallStates state;
  final MallBloc bloc;

  /// The store's own grid of [items] with the price bar under it. [gridKey] makes a new grid start at the top.
  final Widget Function({
    required List<MallEntity> items,
    required bool isLoading,
    Key? gridKey,
  }) grid;

  /// The pages of a kind with picks: one page per id of [StoreKind.pickIds], the one of [selected] shown, a sideways swipe calls [onSelect]
  /// with the id it lands on and a change of [selected] (a tap on the strip) moves the pages. [page] builds the body of one pick.
  final Widget Function({
    required List<int> ids,
    required int? selected,
    required ValueChanged<int> onSelect,
    required Widget Function(int id) page,
  }) pages;
}

/// What a kind's cell looks like instead of the plain one (null from [StoreKind.cell] = the plain cell).
class StoreKindCell {
  const StoreKindCell({
    required this.topLine,
    required this.center,
    this.dimmed = false,
  });

  /// The text where the plain cell says "N days"; a kind with such a cell also has no "try on" button.
  final String topLine;

  /// What the plain cell draws in the middle (the picture and the name).
  final Widget center;

  /// Greyed out (a value someone else holds).
  final bool dimmed;
}

abstract class StoreKind {
  const StoreKind();

  int get wareType;

  /// The tab's name and the texts of its empty state (translation keys); the store lists the kind as a tab with them.
  String get label;
  String get emptyTitle;
  String get emptySub;

  /// Loaded together with the list of the tab (its categories or its items). Null: nothing extra. Contract between the two features: if it cannot load it THROWS a clear exception (the store then shows an error with "retry"); a failure turned into an empty answer shows the tab as empty.
  Future<Object?> loadExtra() async => null;

  /// The part of [items] the tab shows for what the user picked ([picked]: the id of the category, null = the default one).
  List<MallEntity> visibleItems(List<MallEntity> items, Object? extra, int? picked) => items;

  /// The pick that is really in effect (a pick that is not in [extra] falls back to the first).
  int? effectivePick(List<MallEntity> items, Object? extra, int? picked) => picked;

  /// The picks the tab is split into (the ids of its categories), in the order of the strip; empty = the tab is one page. Swiping sideways in a
  /// tab that has picks goes through them first, and only past the last one (or before the first) on to the next (or previous) kind.
  List<int> pickIds(Object? extra) => const [];

  /// The tab body; null = the plain grid.
  Widget? buildTab(BuildContext context, StoreKindTab tab) => null;

  StoreKindCell? cell(BuildContext context, MallEntity item, {required VoidCallback preview}) => null;

  /// What the purchase dialog shows of [item]; null = the item's picture.
  Widget? confirmPreview(MallEntity item) => null;

  /// The tap on the preview of a cell (the card that wears the item).
  void previewTap(BuildContext context, MallEntity item, MallOrBagType tabType) {}

  /// The line on an item that cannot be bought now (held by someone else); null when it is not held.
  String? heldLabel(MallEntity item, BuildContext context) => null;

  /// This kind is bought through its own endpoint ([buy]), not through the store's purchase of a ware id.
  bool get hasOwnPurchase => false;

  /// The request of that purchase; null = nothing to send (an id the kind cannot read).
  ResultFuture<BaseResponse<String>>? buy(String itemId, String idempotencyKey) => null;

  /// A refusal that means "the list is out of date" (taken, or off sale): the store reloads the tab and says [reservedMessage].
  bool isReservedFailure(Object failure) => false;

  String reservedMessage() => '';
}

class StoreKinds {
  StoreKinds._();

  static final Map<int, StoreKind> _kinds = {};

  static void register(StoreKind kind) => _kinds[kind.wareType] = kind;

  static StoreKind? of(int wareType) => _kinds[wareType];

  static Iterable<StoreKind> get all => _kinds.values;

  static bool has(int wareType) => _kinds.containsKey(wareType);

  /// The line to say why [item] cannot be bought, from the kind that holds it back.
  static String? heldLabel(MallEntity item, BuildContext context) {
    for (final kind in _kinds.values) {
      final label = kind.heldLabel(item, context);
      if (label != null) return label;
    }
    return null;
  }

  /// Tests: forget every kind.
  static void clearForTest() => _kinds.clear();
}

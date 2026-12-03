import 'package:general/src/features/mall/bag_sections.dart';
import 'package:general/src/features/mall/presentation/store_tabs.dart';

/// One tab of the bag: a built-in kind ([tab]) or a section a feature added ([section]); exactly one is set.
class BagEntry {
  const BagEntry.tab(StoreTab this.tab) : section = null;
  const BagEntry.section(BagSectionSpec this.section) : tab = null;

  final StoreTab? tab;
  final BagSectionSpec? section;

  @override
  bool operator ==(Object other) => other is BagEntry && other.tab == tab && other.section?.slug == section?.slug;

  @override
  int get hashCode => Object.hash(tab, section?.slug);
}

/// The tabs of the bag in the order of the store's tabs (`StoreShelf.shown`: one list for both screens). The built-in tabs are [tabs]
/// (`StoreTab.shownInBag`); a section that names its kind's ware type stands where that kind stands in the store and is left out while the
/// store has the kind stopped; a section that names none goes after every tab, by its `order`.
List<BagEntry> bagEntries(List<StoreTab> tabs, List<BagSectionSpec> sections) {
  final shelfAt = {
    for (final (i, shelf) in StoreShelf.shown.indexed) shelf.wareType: i,
  };
  final placed = <BagSectionSpec>[];
  final last = <BagSectionSpec>[];
  for (final s in sections) {
    if (s.wareType == null) {
      last.add(s);
    } else if (shelfAt.containsKey(s.wareType)) {
      placed.add(s);
    }
  }
  placed.sort((a, b) => shelfAt[a.wareType]!.compareTo(shelfAt[b.wareType]!));
  last.sort((a, b) => a.order.compareTo(b.order));

  final out = <BagEntry>[];
  var next = 0;
  for (final tab in tabs) {
    final at = shelfAt[tab.wareType];
    if (at != null) {
      while (next < placed.length && shelfAt[placed[next].wareType]! < at) {
        out.add(BagEntry.section(placed[next++]));
      }
    }
    out.add(BagEntry.tab(tab));
  }
  while (next < placed.length) {
    out.add(BagEntry.section(placed[next++]));
  }
  return [...out, for (final s in last) BagEntry.section(s)];
}

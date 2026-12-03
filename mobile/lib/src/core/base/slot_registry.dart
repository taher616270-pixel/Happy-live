import 'package:general/src/core/base/app_features.dart';

/// One thing a feature puts into a place the base owns (a bottom tab, a
/// profile menu row, a launch prompt, a banner…). The base never names the
/// feature: it asks the registry for the entries of that place and draws them.
///
/// Every entry carries the same four facts, so ordering, gating and removal
/// work identically for all places:
/// * [id]      stable key, unique inside one place;
/// * [order]   ascending; ties break by [id] so the result never depends on
///             registration order;
/// * [feature] the `features.<slug>` key that owns the entry. When the server
///             has closed that feature the entry disappears (absent = open);
/// * a feature that is not installed never registers, so the entry is simply
///   not there.
abstract class SlotEntry {
  String get id;

  int get order;

  /// Slug of the owning feature, or null for entries the base itself owns.
  String? get feature;
}

/// The registry of one place. Create it as a top-level `final` next to the
/// entry type, e.g. `final homeActions = SlotRegistry<HomeAction>('home.action')`.
class SlotRegistry<T extends SlotEntry> {
  SlotRegistry(this.name);

  /// Place name, only for diagnostics.
  final String name;

  final Map<String, T> _byId = <String, T>{};

  /// Adds [entry]. A second entry with the same id is ignored (the first
  /// registration wins) so a module registered twice — a hot restart, a test —
  /// never doubles a row; in debug builds it also fails loudly when the two
  /// are different objects, because that means two features chose one id.
  void register(T entry) {
    final existing = _byId[entry.id];
    if (existing != null) {
      assert(identical(existing, entry) || existing == entry || _sameEntry(existing, entry),
          'Slot "$name": id "${entry.id}" is already taken by another entry.');
      return;
    }
    _byId[entry.id] = entry;
  }

  /// A module registered again (logout, tests) builds the same entry with fresh
  /// closures, so identity and `==` cannot tell it from a clash. It is the same
  /// entry when the id's owner (type, feature and order) is unchanged; a second
  /// feature that picks the same id has a different feature slug.
  static bool _sameEntry(SlotEntry a, SlotEntry b) =>
      a.runtimeType == b.runtimeType && a.feature == b.feature && a.order == b.order;

  /// Entries to draw now: gated by the server's feature table, ordered.
  /// [appBuild] feeds the feature's minimum-version rule.
  List<T> visible({int? appBuild}) {
    final out = _byId.values
        .where((e) =>
            e.feature == null ||
            AppFeatures.isEnabled(e.feature!, appBuild: appBuild))
        .toList()
      ..sort((a, b) {
        final byOrder = a.order.compareTo(b.order);
        return byOrder != 0 ? byOrder : a.id.compareTo(b.id);
      });
    return List.unmodifiable(out);
  }

  /// Everything registered, ignoring the server's table (tests, tooling).
  List<T> get all => List.unmodifiable(_byId.values);

  bool get isEmpty => _byId.isEmpty;

  /// Test seam and sign-out for per-user places.
  void clear() => _byId.clear();
}

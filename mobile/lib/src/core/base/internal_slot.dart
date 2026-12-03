import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// One thing an addon puts into a place its parent feature offers (a tool,
/// a tab, a panel, a banner…). Same shape as the
/// base's own places ([SlotEntry]), plus [requires].
///
/// [T] is whatever the place draws or calls: a `WidgetBuilder`, a handler
/// function, a small config object. The parent decides it when it declares
/// the place.
class InternalSlot<T> implements SlotEntry {
  const InternalSlot({
    required this.id,
    required this.order,
    required this.builder,
    this.feature,
    this.requires = const [],
  });

  @override
  final String id;
  @override
  final int order;

  /// Slug of the addon that owns the entry (null: the parent's own entry).
  @override
  final String? feature;

  final T builder;

  /// Other feature slugs the entry needs open on the server; one closed slug
  /// hides it. Which features are installed is decided at build time by
  /// `tools/feature.sh`, not here.
  final List<String> requires;
}

/// A place inside a feature, declared by that feature (the parent) in its
/// `api.dart` as a top-level `final`, e.g.
/// `final panelToolSlot = InternalSlotPlace<WidgetBuilder>('panel.tool', parent: 'panel');`
///
/// Only the parent and its addons (`of: <parent>` in tools/features.yaml)
/// register here.
///
/// Closing: the parent closed on the server hides every entry, an unknown id
/// finds nothing, an empty place draws nothing. A slug the server never sent
/// counts as open (the [AppFeatures] contract), so the server table can only
/// close a place, never be required to open one.
class InternalSlotPlace<T> {
  InternalSlotPlace(this.name, {required this.parent})
      : _registry = SlotRegistry<InternalSlot<T>>(name);

  final String name;

  /// Slug of the feature that declares the place.
  final String parent;

  final SlotRegistry<InternalSlot<T>> _registry;

  void register(InternalSlot<T> entry) => _registry.register(entry);

  /// Entries to draw now, ordered (ties by id).
  List<InternalSlot<T>> visible({int? appBuild}) {
    bool open(String slug) => AppFeatures.isEnabled(slug, appBuild: appBuild);
    if (!open(parent)) return const [];
    return List.unmodifiable(_registry
        .visible(appBuild: appBuild)
        .where((e) => e.requires.every(open)));
  }

  /// The visible entry with [id], or null when it is unknown, hidden or
  /// [id] is null — the caller then draws nothing instead of failing.
  InternalSlot<T>? entryFor(String? id, {int? appBuild}) {
    if (id == null) return null;
    for (final e in visible(appBuild: appBuild)) {
      if (e.id == id) return e;
    }
    return null;
  }

  /// Everything registered, ignoring the server's table (tests, tooling).
  List<InternalSlot<T>> get all => _registry.all;

  /// Test seam.
  void clear() => _registry.clear();
}

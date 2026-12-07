import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/core/ui/feature_pending.dart';

/// The data a screen hands to whoever fills one of its places: plain values
/// under generic names (`sessionId`, `participants`, `viewerId`), never a type
/// that belongs to one feature. The screen decides the names and documents them
/// next to the code that opens the place.
class PlaceContext {
  const PlaceContext([this.values = const <String, Object?>{}]);

  final Map<String, Object?> values;

  T? get<T>(String key) {
    final value = values[key];
    return value is T ? value : null;
  }
}

/// One realtime message as a place hands it to a filler: its type name, the
/// payload, and whether the backend published it (no sender identity).
class PlaceMessage {
  const PlaceMessage({
    required this.type,
    required this.payload,
    this.fromServer = false,
  });

  final String type;
  final Map<String, dynamic> payload;
  final bool fromServer;
}

/// What a feature puts into a place. The screen that owns the place names it
/// with a text key, reads it, and knows no feature; the feature registers the
/// entry under that key and knows no screen. [data] carries what the screen
/// asked for (a builder, a handler, a value), under names the owning screen
/// documents.
class PlaceEntry implements SlotEntry {
  const PlaceEntry({
    required this.id,
    this.feature,
    this.order = 0,
    this.data = const <String, Object?>{},
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final Map<String, Object?> data;

  T? get<T>(String key) {
    final value = data[key];
    return value is T ? value : null;
  }
}

/// The place whose entries add a value to the app-check request: an entry's id is
/// the request key and its data `read` is a `Future<Object?> Function()`.
const String appCheckParamsPlace = 'app_check.params';

/// The place whose first entry draws a way for someone who cannot sign in to ask for help, on the welcome screen
/// (a top corner button): its data `builder` is a [PlaceWidgetBuilder] with the arg `color`, a `Color`, for the icon.
const String welcomeSupportPlace = 'welcome.support';

/// The place the owner's page of a host owns: each entry's data `builder` is a `Widget Function(BuildContext)` the page draws above its content, in
/// order (what waits for the owner's answer). The page reads it and a feature fills it; neither names the other.
const String ownerPageTopPlace = 'owner_page.top';

/// The place the page of the list a user may join owns, the same way: each entry's data `builder` is a `Widget Function(BuildContext)` the page
/// draws above the list, in order (what waits for this user's answer). The page reads it and a feature fills it; neither names the other.
const String joinListTopPlace = 'join_list.top';

/// The places of the app by their text key (`area.actions`, `area.effects`,
/// `panel.preview`). A place nobody fills is empty; a place nobody reads
/// is never looked at. The base holds the keys' entries and nothing else: it
/// does not know which screen owns a key or which feature fills it.
abstract final class Places {
  const Places._();

  static final Map<String, SlotRegistry<PlaceEntry>> _byKey = {};

  static SlotRegistry<PlaceEntry> _of(String key) =>
      _byKey.putIfAbsent(key, () => SlotRegistry<PlaceEntry>(key));

  /// Registering the same id twice in one place keeps the first (a container
  /// rebuild runs the modules again).
  static void register(String place, PlaceEntry entry) =>
      _of(place).register(entry);

  /// Entries to draw now: the server's feature table applied, ordered.
  static List<PlaceEntry> entries(String place, {int? appBuild}) =>
      _byKey[place]?.visible(appBuild: appBuild) ?? const <PlaceEntry>[];

  /// The entry [id] in [place], or null when nobody filled it.
  static PlaceEntry? entry(String place, String id, {int? appBuild}) {
    for (final e in entries(place, appBuild: appBuild)) {
      if (e.id == id) return e;
    }
    return null;
  }

  /// An action with an answer. The entry that offers it keeps under `call` a
  /// `Future<Map<String, Object?>> Function(Map<String, Object?> args)`; the
  /// asker names the place, the arguments, and optionally which entry ([id]).
  /// With no [id] the first open entry that offers a `call` answers. Null when
  /// nobody does (the feature that offers it is not installed or is closed).
  /// A failure of the action reaches the asker: the answer is its to read.
  static Future<Map<String, Object?>?> call(
    String place,
    Map<String, Object?> args, {
    String? id,
    int? appBuild,
  }) async {
    for (final e in entries(place, appBuild: appBuild)) {
      if (id != null && e.id != id) continue;
      final fn = e.get<Future<Map<String, Object?>> Function(Map<String, Object?>)>('call');
      if (fn == null) continue;
      return fn(args);
    }
    final context = args['context'];
    if (context is BuildContext) showFeaturePending(context);
    return null;
  }

  /// A value an entry of [place] keeps under [key] (a read-only closure the owner of the place offers), or null.
  static T? read<T>(String place, String key, {int? appBuild}) {
    for (final e in entries(place, appBuild: appBuild)) {
      final v = e.get<T>(key);
      if (v != null) return v;
    }
    return null;
  }

  /// A yes/no question the owner of [place] answers with a `bool Function()` under [key]; false when nobody does.
  static bool flag(String place, String key, {int? appBuild}) =>
      read<bool Function()>(place, key, appBuild: appBuild)?.call() ?? false;

  /// Drops the entries of one place (a registry that fronts it, cleared in a test).
  static void clearPlace(String place) => _byKey[place]?.clear();

  /// Test seam.
  static void clear() => _byKey.clear();
}

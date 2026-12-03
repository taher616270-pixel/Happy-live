import 'package:flutter/foundation.dart';

import 'package:general/src/core/constants/enums.dart';

/// The list of broadcasts on air as the rest of the app reads it: other screens (the room's exit panel, the PK invite sheet) show
/// it without knowing who fetches it. The live feature provides the source; a build without it has none and those screens show
/// an empty list.
class BroadcastFeedState {
  const BroadcastFeedState({this.items = const <Object>[], this.request = RequestState.idle});

  
  /// The cards, as the feature that lists them built them.
  final List<Object> items;
  final RequestState request;
}

abstract interface class BroadcastFeedSource {
  ValueListenable<BroadcastFeedState> get state;

  /// Loads the first page again.
  Future<void> refresh();
}

abstract final class BroadcastFeed {
  const BroadcastFeed._();

  static BroadcastFeedSource Function()? _source;

  static bool get available => _source != null;

  /// The source is made on first use (the feature's list needs its network client, which a module registering it may not have
  /// yet). Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(BroadcastFeedSource Function() source) => _source = source;

  static BroadcastFeedSource? get current => _source?.call();

  /// The state to listen to; an unchanging empty one when nothing provides the feed.
  static ValueListenable<BroadcastFeedState> get state => current?.state ?? _none;

  static final ValueNotifier<BroadcastFeedState> _none = ValueNotifier(const BroadcastFeedState());

  /// Loads the first page when nothing was loaded yet.
  static Future<void> ensureLoaded() async {
    final source = current;
    if (source == null || source.state.value.items.isNotEmpty) return;
    await source.refresh();
  }

  static Future<void> refresh() async => current?.refresh();

  static void clear() => _source = null;
}

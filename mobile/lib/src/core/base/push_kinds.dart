import 'dart:convert';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/network/swallowed.dart';

/// What a feature does when a push of its kind arrives. The kind is `data.data.kind`: the push carries `data` as a JSON string with a
/// `kind` inside. [onReceived] runs in the app's isolate (the app is open, or opened by the push); [onBackground] runs in the separate
/// isolate that handles a push while the app is in the background, where nothing of the app is alive.
class PushKind {
  const PushKind(this.kind, {this.onReceived, this.onBackground});

  final String kind;
  final void Function(Map<String, dynamic> data)? onReceived;
  final Future<void> Function(Map<String, dynamic> data)? onBackground;
}

/// A module that handles push kinds.
abstract interface class PushKindOwner {
  List<PushKind> get pushKinds;
}

/// The place a push is told to the feature that owns its kind. The base reads only the kind; the feature gives the handlers.
abstract final class PushKinds {
  const PushKinds._();

  static final Map<String, PushKind> _byKind = {};

  /// The kinds of every module that owns some. Safe to repeat. The background isolate calls it too: it builds the same registry from the
  /// same module list the app is assembled from.
  static void collect(Iterable<FeatureModule> modules) {
    for (final module in modules) {
      if (module is! PushKindOwner) continue;
      for (final kind in (module as PushKindOwner).pushKinds) {
        _byKind[kind.kind] = kind;
      }
    }
  }

  /// Told of every push that arrives while the app is open (before any kind owner). A listener never throws into the push path.
  static final List<void Function(Map<String, dynamic> data)> foregroundListeners = [];

  static void notifyForeground(Map<String, dynamic> data) {
    for (final listener in List.of(foregroundListeners)) {
      try {
        listener(data);
      } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'PushKinds.notifyForeground'); }
    }
  }

  static void register(PushKind kind) => _byKind[kind.kind] = kind;

  static void clear() => _byKind.clear();

  /// `data.data.kind`, or null when the push has none. Throws on a corrupt JSON string.
  static String? kindOf(Map<String, dynamic> data) {
    final raw = data['data'];
    if (raw is! String || raw.isEmpty) return null;
    final decoded = jsonDecode(raw);
    return decoded is Map ? decoded['kind']?.toString() : null;
  }

  /// Tells the owner of the push's kind. Returns whether a kind owner took it.
  static bool received(Map<String, dynamic> data) {
    final kind = kindOf(data);
    final handler = kind == null ? null : _byKind[kind];
    if (handler == null) return false;
    handler.onReceived?.call(data);
    return true;
  }

  static Future<void> receivedInBackground(Map<String, dynamic> data) async {
    final kind = kindOf(data);
    final handler = kind == null ? null : _byKind[kind];
    await handler?.onBackground?.call(data);
  }
}

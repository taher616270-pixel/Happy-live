import 'dart:async';

import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:general/src/components/utd_stream/join_timeline.dart';

/// The stream token of a room, asked for at the TAP instead of when the room screen has been built, so the mint
/// (about 300 ms on the server) runs beside the enter-room request and the route push. The room screen's token
/// provider [take]s the request that is already in flight and only asks for its own when there is none.
///
/// One request per room, used once. A request older than [ttl] is dropped: a token is minted per join and the
/// engine ties it to the moment of the join, so a stale one is worth less than a fresh mint.
abstract final class EarlyStreamToken {
  const EarlyStreamToken._();

  static const Duration ttl = Duration(seconds: 30);

  @visibleForTesting
  static DateTime Function() now = DateTime.now;

  static final Map<String, _Early> _byRoom = <String, _Early>{};

  /// Starts [fetch] for [roomId] now (the caller owns what it asks, e.g. the role and the seats). A second [start] for the
  /// same room replaces the first. [fetch] must not throw for an ordinary refusal: it hands that back as its value.
  static void start(String roomId, Future<Object?> Function() fetch) {
    JoinTimeline.mark('tokenReq');
    final future = Future<Object?>.sync(fetch);
    // Never taken (the user left before the screen asked): the error is not anyone's to handle.
    unawaited(future.then<void>((_) => JoinTimeline.mark('tokenResp'), onError: (_) {}));
    final at = now();
    _byRoom.removeWhere((_, e) => at.difference(e.at) > ttl);
    _byRoom[roomId] = _Early(future, at);
  }

  /// The request in flight (or finished) for [roomId], once; null when there is none or it is too old.
  static Future<T>? take<T>(String roomId) {
    final early = _byRoom.remove(roomId);
    if (early == null) return null;
    if (now().difference(early.at) > ttl) return null;
    return early.future.then((value) => value as T);
  }

  /// Forgets what was started for [roomId] (the entry failed before the screen could take it).
  static void discard(String roomId) => _byRoom.remove(roomId);

  static void resetForTest() {
    _byRoom.clear();
    now = DateTime.now;
  }
}

class _Early {
  _Early(this.future, this.at);

  final Future<Object?> future;
  final DateTime at;
}

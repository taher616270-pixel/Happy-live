import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';

/// A place a feature fills with the closures of its running session (what to draw, what to call, the handlers it keeps by message type), read by whoever
/// hosts that session. It knows no feature: the key names are the host's and the filler's to agree on. Nothing is filled, nothing happens.
class SessionPlace {
  const SessionPlace(this.place, {this.handlersKey = 'handlers'});

  final String place;

  /// The key under which the filler keeps its map of handlers by message type (read by [deliver]).
  final String handlersKey;

  /// What the filler keeps under [key], or null when nobody fills the place or the value is not a [T].
  T? read<T>(String key) => Places.read<T>(place, key);

  /// Calls the filler's no-argument function under [key], if there is one.
  void call(String key) => read<void Function()>(key)?.call();

  /// Awaits the filler's async function under [key]; done at once when there is none.
  Future<void> end(String key) => read<Future<void> Function()>(key)?.call() ?? Future<void>.value();

  Widget draw(String key) => read<Widget Function()>(key)?.call() ?? const SizedBox.shrink();

  Widget draw1<A>(String key, A a) => read<Widget Function(A)>(key)?.call(a) ?? const SizedBox.shrink();

  Widget draw2<A, B>(String key, A a, B b) => read<Widget Function(A, B)>(key)?.call(a, b) ?? const SizedBox.shrink();

  /// The four moments of a session as plain callbacks: the filler's `leave`, `minimize`, `closeScreen` and `tearDown`.
  ({VoidCallback onExit, VoidCallback onMinimize, VoidCallback onScreenClosed, VoidCallback cleanup}) hooks() => (
        onExit: () => call('leave'),
        onMinimize: () => call('minimize'),
        onScreenClosed: () => call('closeScreen'),
        cleanup: () => call('tearDown'),
      );

  /// Hands [data] to the filler's handler for [type] (from the map under [handlersKey]); a type nobody handles is dropped.
  void deliver(String type, Map<String, dynamic> data) =>
      read<Map<String, void Function(Map<String, dynamic>)>>(handlersKey)?[type]?.call(data);
}

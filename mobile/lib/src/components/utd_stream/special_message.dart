import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';

/// The special message a room's message box can switch on: while it is on, each
/// message sent is also shown as a flying message and charged. The feature that
/// owns it (`special_message`) registers how; with none registered the message
/// box does not draw the switch at all.
abstract interface class SpecialMessage {
  /// Whether the special message is switched on right now.
  ValueListenable<bool> get isEnabled;

  void enable();

  /// Switching it off spends nothing.
  void disable();

  /// The price per message as the server sent it (`special_message_coin`), or an
  /// empty string when it could not be read: unknown, never "0".
  Future<String> fetchPrice();

  /// Sends [message] as a special message in the room [roomId].
  void send({required String roomId, required String message});

  /// A special message arrived from the room's wire: [payload] is the whole
  /// frame as it came (`{"messageContent": {..}}`); show it.
  void received(Map<String, dynamic> payload);

  /// The zero-size listener a host (the room, the live stream) draws so a refused
  /// send tells the sender why. Hosts ask the port, so they never import the feature.
  Widget get rejectionListener;
}

class _NoMessage implements SpecialMessage {
  const _NoMessage();

  static final ValueNotifier<bool> _off = ValueNotifier<bool>(false);

  @override
  ValueListenable<bool> get isEnabled => _off;

  @override
  void enable() {}

  @override
  void disable() {}

  @override
  Future<String> fetchPrice() async => '';

  @override
  void send({required String roomId, required String message}) {}

  @override
  void received(Map<String, dynamic> payload) {}

  @override
  Widget get rejectionListener => const SizedBox.shrink();
}

abstract final class SpecialMessages {
  const SpecialMessages._();

  static const SpecialMessage none = _NoMessage();

  static SpecialMessage _current = none;

  /// False when nothing provided a special message: the switch is not drawn.
  static bool get available => !identical(_current, none);

  static SpecialMessage get current => _current;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(SpecialMessage message) => _current = message;

  static void clear() => _current = none;
}

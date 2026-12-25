import 'dart:math';

import 'package:general/src/features/room/special_message/special_message_end_points.dart';
import 'package:general/src/core/index.dart';

/// The server side of the special message: the paid send and the price it
/// charges (`special_message_coin`).
class SpecialMessageRemote {
  SpecialMessageRemote([ApiClient? api]) : _api = api ?? ApiClient();

  final ApiClient _api;

  /// The key of each message whose answer never came, by room and text.
  final Map<(String, String), String> _unanswered = {};

  /// Sends [message] as a special message in the room [roomId]. Throws on a
  /// refusal (not enough coins, a failed request): the caller reads the reason.
  ///
  /// The `Idempotency-Key` header: the server charges and flies one key once.
  /// A message keeps its key until the server takes it, so sending it again after
  /// a lost answer is not a second charge. A refusal charged nothing, so its key
  /// is still good; only a conflict (the key paid another price) asks for a new one.
  Future<void> send(String roomId, String message) async {
    final sent = (roomId, message);
    final key = _unanswered.putIfAbsent(sent, sendKey);
    void settle() {
      if (_unanswered[sent] == key) _unanswered.remove(sent);
    }

    final answer = await _api.post(
      SpecialMessageEndPoints.specialMessage,
      data: {'room_id': roomId, 'message': message},
      options: Options(headers: {'Idempotency-Key': key}),
    );
    answer.fold((failure) {
      if (failure is Conflict) settle();
      throw failure;
    }, (_) => settle());
  }

  /// 32 hex characters from the secure random source.
  static String sendKey() {
    final random = Random.secure();
    return List.generate(16, (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
  }

  /// The price per message as the server sent it, or an empty string when it
  /// is not there: unknown, never "0".
  Future<String> fetchPrice() async {
    final answer = await _api.post(
      SpecialMessageEndPoints.getConfigKey,
      data: {
        'keys': ['special_message_coin'],
        'enable-special': 1,
      },
    );
    final response = answer.fold((failure) => throw failure, (response) => response);
    final data = response.data is Map ? response.data['data'] : null;
    final price = data is Map ? data['special_message_coin'] : null;
    return price?.toString() ?? '';
  }
}

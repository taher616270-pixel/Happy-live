import 'package:general/src/core/base/remote_settings_listeners.dart';

/// How many messages a person may send to someone who is not a friend, as the administrator set it in the panel (Chat settings, maximum
/// messages, or no limit). The server holds the number and refuses the one after it; the app tells the sender first, with the same number.
/// The app settings carry it (`limit_chat_message`, `limit_chat_message_unlimited`); until they have been read the app asks nothing and the server
/// decides (it answers 429 when the number is reached), so a phone that never read the settings cannot stop a sender the administrator allowed.
abstract final class StrangerMessageCap {
  const StrangerMessageCap._();

  static int _max = 0;
  static bool _unlimited = false;
  static bool _read = false;

  static int get max => _max;
  static bool get unlimited => _unlimited;

  /// Called once at the start of the module: the cap follows every answer of the app settings.
  static void listen() => RemoteSettings.listen(apply);

  static void apply(Map<String, dynamic> settings) {
    final max = settings['limit_chat_message'];
    if (max is num && max >= 0) {
      _max = max.toInt();
      _read = true;
    }
    final unlimited = settings['limit_chat_message_unlimited'];
    if (unlimited is bool) _unlimited = unlimited;
  }

  /// True when [alreadySent] messages (mine, in this conversation) are the most that may go to someone who is not a friend.
  static bool reached(int alreadySent) => _read && !_unlimited && alreadySent >= _max;

  static void resetForTest() {
    _max = 0;
    _unlimited = false;
    _read = false;
  }
}

import 'package:flutter/material.dart';

/// Owner setting of the room: show the All / Chat / Games / Gift filter row
/// above the in-room chat (audio and live). Hidden unless the owner turns it
/// on (app#186); the room says so in `chat_tabs_enabled`, and the owner's
/// change reaches the people already inside as the `chatTabsEnabled` message.
class RoomChatTabs {
  RoomChatTabs._();

  static const bool defaultEnabled = false;

  static final ValueNotifier<bool> enabled =
      ValueNotifier<bool>(defaultEnabled);

  /// The mode id of the cinema room, whose chat draws the tabs vertically beside the list.
  static const String cinemaModeId = '5';
}

/// Builds [builder]'s filter row only while the room setting (or [forced], for
/// tests) says it is on; otherwise it takes no space.
class RoomChatTabsGate extends StatelessWidget {
  const RoomChatTabsGate({
    required this.builder,
    this.forced,
    super.key,
  });

  final bool? forced;
  final WidgetBuilder builder;

  @override
  Widget build(BuildContext context) {
    final forced = this.forced;
    if (forced != null) {
      return forced ? builder(context) : const SizedBox.shrink();
    }
    return ValueListenableBuilder<bool>(
      valueListenable: RoomChatTabs.enabled,
      builder: (context, on, _) =>
          on ? builder(context) : const SizedBox.shrink(),
    );
  }
}

import 'package:flutter/material.dart';

/// Owner setting of the room: show the All / Chat / Games / Gift filter row
/// above the in-room chat (audio and live). Hidden unless the owner turns it
/// on (app#186); the room says so in `chat_tabs_enabled`, and the owner's
/// change reaches the people already inside as the `chatTabsEnabled` message.
class LiveChatTabs {
  LiveChatTabs._();

  static const bool defaultEnabled = false;

  static final ValueNotifier<bool> enabled =
      ValueNotifier<bool>(defaultEnabled);
}

/// Builds [builder]'s filter row only while the room setting (or [forced], for
/// tests) says it is on; otherwise it takes no space.
class LiveChatTabsGate extends StatelessWidget {
  const LiveChatTabsGate({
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
      valueListenable: LiveChatTabs.enabled,
      builder: (context, on, _) =>
          on ? builder(context) : const SizedBox.shrink(),
    );
  }
}

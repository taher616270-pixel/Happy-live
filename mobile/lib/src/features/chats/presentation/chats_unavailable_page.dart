import 'package:flutter/material.dart';
import 'package:general/src/core/ui/app_empty_state.dart';
import 'package:general/src/features/chats/chat_strings.dart';

/// What the chat tab shows while the server has no Pusher keys: the chat has no mode without realtime, so no
/// half-working screen is offered (no list, no composer).
class ChatsUnavailablePage extends StatelessWidget {
  const ChatsUnavailablePage({super.key});

  @override
  Widget build(BuildContext context) {
    return const AppEmptyState(
      title: ChatStrings.chatUnavailable,
      message: ChatStrings.chatUnavailableHint,
      icon: Icons.cloud_off_outlined,
    );
  }
}

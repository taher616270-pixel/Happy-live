import 'package:flutter/material.dart';

import '../controller/chat_controller.dart';
import '../models/chat_message.dart';
import '../models/slots.dart';
import '../theme/utd_room_scope.dart';
import '../theme/utd_room_theme.dart';

/// The default chat of the room page (4.1.0): the newest line at the bottom, next to the controls bar, bubbles as wide as their text (at most
/// 78% of the line), on the start side, with a fade at the top; the colors come from the room theme only.
class UTDDefaultMessageList extends StatelessWidget {
  final UTDChatController chatController;

  /// The app's message slot (null keeps the default bubble) and the lookup that gives it the sender's data.
  final UTDMessageSlotBuilder? messageBuilder;
  final UTDMemberData? Function(String identity)? memberOf;

  /// The identity of this device, to mark the lines it wrote.
  final String? localIdentity;

  /// A press and hold on a chat line (not a system line): `UTDAudioRoomConfig.onMessageLongPress`.
  final void Function(UTDMessageSlotData message)? onMessageLongPress;

  const UTDDefaultMessageList({
    super.key,
    required this.chatController,
    this.messageBuilder,
    this.memberOf,
    this.localIdentity,
    this.onMessageLongPress,
  });

  @override
  Widget build(BuildContext context) {
    final scope = UTDRoomScope.maybeOf(context);
    final theme = scope?.theme ?? const UTDRoomTheme();
    return ValueListenableBuilder<List<UTDChatMessage>>(
      valueListenable: chatController.messages,
      builder: (context, messages, __) {
        if (messages.isEmpty) {
          if (scope == null) return const SizedBox.shrink();
          return Padding(
            padding: const EdgeInsets.all(16),
            child: Align(
              alignment: AlignmentDirectional.bottomStart,
              child: Text(scope.strings.emptyChatHint, style: TextStyle(color: theme.onSurfaceMuted, fontSize: 13)),
            ),
          );
        }

        // reverse: the newest line (the last of the list) is index 0, at the bottom, and stays in view while the user is at the bottom.
        final list = ListView.builder(
          reverse: true,
          padding: const EdgeInsetsDirectional.only(start: 12, end: 12, top: 24, bottom: 8),
          itemCount: messages.length,
          itemBuilder: (context, i) {
            final msg = messages[messages.length - 1 - i];
            final slot = messageBuilder;
            if (slot != null) {
              final senderId = msg.senderIdentity ?? msg.senderUserId;
              final custom = slot(
                context,
                UTDMessageSlotData(
                  message: msg,
                  sender: msg.senderIdentity == null ? null : memberOf?.call(msg.senderIdentity!),
                  isMine: localIdentity != null && (senderId == localIdentity),
                  isSystem: msg.userData['system'] == true,
                ),
              );
              if (custom != null) return custom;
            }
            final bubble = _MessageBubble(message: msg, theme: theme);
            final onLong = onMessageLongPress;
            if (onLong == null || msg.userData['system'] == true) return bubble;
            final senderId = msg.senderIdentity ?? msg.senderUserId;
            return GestureDetector(
              behavior: HitTestBehavior.translucent,
              onLongPress: () => onLong(UTDMessageSlotData(
                message: msg,
                sender: msg.senderIdentity == null ? null : memberOf?.call(msg.senderIdentity!),
                isMine: localIdentity != null && (senderId == localIdentity),
              )),
              child: bubble,
            );
          },
        );
        // A fade over the top 24 dp: old lines leave softly instead of being cut.
        return ShaderMask(
          blendMode: BlendMode.dstIn,
          shaderCallback: (rect) => const LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [Color(0x00FFFFFF), Color(0xFFFFFFFF)],
            stops: [0.0, 0.12],
          ).createShader(rect),
          child: list,
        );
      },
    );
  }
}

class _MessageBubble extends StatelessWidget {
  final UTDChatMessage message;
  final UTDRoomTheme theme;

  const _MessageBubble({required this.message, required this.theme});

  @override
  Widget build(BuildContext context) {
    final isSystem = message.userData['system'] == true;
    final maxWidth = MediaQuery.sizeOf(context).width * 0.78;
    final decoration = BoxDecoration(
      color: theme.bubbleBackground,
      borderRadius: BorderRadius.circular(14),
      border: theme.brightness == Brightness.light ? Border.all(color: theme.outline.withValues(alpha: 0.5), width: 1) : null,
    );

    // A system line (an admin promoted, comments locked): the same bubble, no sender, secondary ink, never italic.
    final content = isSystem
        ? Text(message.text, style: TextStyle(color: theme.onSurfaceMuted, fontSize: 13, height: 1.35))
        : Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: '${message.senderName}  ',
                  style: TextStyle(color: theme.bubbleSenderColor, fontSize: 13, fontWeight: FontWeight.w600),
                ),
                TextSpan(text: message.text, style: TextStyle(color: theme.bubbleText, fontSize: 14, height: 1.35)),
              ],
            ),
          );

    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Align(
        alignment: AlignmentDirectional.centerStart,
        child: ConstrainedBox(
          constraints: BoxConstraints(maxWidth: maxWidth),
          child: DecoratedBox(
            decoration: decoration,
            child: Padding(padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6), child: content),
          ),
        ),
      ),
    );
  }
}

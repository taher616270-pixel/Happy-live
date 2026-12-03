import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/common/message_clock.dart';
import 'package:general/src/features/chats/chat_strings.dart';

class UnsupportedMessageBubble extends StatelessWidget {
  const UnsupportedMessageBubble({super.key, required this.isMe, required this.createdAt});

  final bool isMe;
  final String createdAt;

  @override
  Widget build(BuildContext context) {
    final ink = isMe ? AppRole.onAccent : ColorManager.textPrimary;
    return Row(
      mainAxisAlignment: isMe ? MainAxisAlignment.end : MainAxisAlignment.start,
      children: [
        10.wBox,
        Container(
          padding: context.paddingSymmetric(vertical: 7.5, horizontal: 10),
          decoration: BoxDecoration(
            color: isMe ? AppRole.accent : ColorManager.surfaceCardColor,
            borderRadius: 8.radius,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.info_outline, size: 16.h, color: ink.withValues(alpha: 0.7)),
                  5.wBox,
                  TextWidget(
                    ChatStrings.unsupportedMessage,
                    style: context.bodyMedium.size(15).colorExt(ink.withValues(alpha: 0.85)),
                  ),
                ],
              ),
              5.hBox,
              TextWidget(
                Methods.utcToLocal(createdAt, format: MessageClock.format),
                isTranslate: false,
                style: context.bodySmall.w500.colorExt(ink.withValues(alpha: 0.6)),
              ),
            ],
          ),
        ),
        10.wBox,
      ],
    );
  }
}

import 'package:general/src/features/chats/common/message_clock.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/core/index.dart';

class TheDeletedMessage extends StatelessWidget {
  final String userId, image;
  final String createdAt;

  const TheDeletedMessage({
    super.key,
    required this.createdAt,
    required this.userId,
    required this.image,
  });

  @override
  Widget build(BuildContext context) {
    final bool isMe = Methods.isMe(userId);
    return Row(
      crossAxisAlignment: CrossAxisAlignment.center,
      mainAxisAlignment: isMe ? MainAxisAlignment.end : MainAxisAlignment.start,
      children: [
        if (!isMe)
          ImageViewWidget(
            url: image,
            height: 45,
            width: 45,
            radius: 25,
          ),
         10.wBox,
        IntrinsicWidth(
          child: Material(
            type: MaterialType.transparency,
            child: Container(
              padding: context.paddingSymmetric(
                vertical: 5.5,
                horizontal: 10,
              ),
              decoration: BoxDecoration(
                borderRadius: 4.radius,
                color: isMe ? AppRole.accent : ColorManager.textPrimary,
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Row(
                    mainAxisAlignment:
                        isMe ? MainAxisAlignment.end : MainAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        Icons.do_disturb,
                        color: isMe
                            ? ColorManager.textPrimary
                            : AppRole.textPrimary,
                        size: 20.h,
                      ),
                      10.wBox,
                      FittedBox(
                        child: TextWidget(
                          isMe
                              ? ChatStrings.deletedThisMessage.tr()
                              : ChatStrings.messageWasDeleted.tr(),
                          style: context.bodyMedium.colorExt(
                            isMe
                                ? ColorManager.textPrimary
                                : AppRole.textPrimary,
                          ),
                        ),
                      ),
                    ],
                  ),
                  5.hBox,
                  TextWidget(
                    Methods.utcToLocal(createdAt, format: MessageClock.format),
                    style: context.bodyMedium.w400
                        .colorExt(AppRole.textSecondary),
                  ),
                ],
              ),
            ),
          ),
        ),
         10.wBox,
      ],
    );
  }
}

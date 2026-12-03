import 'package:general/src/features/chats/api.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/chat_row_parts.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/chats.dart';
import 'package:general/src/features/messages/messages.dart' as messages;

class ChatRoomCard extends StatelessWidget {
  final bool isMe;
  final messages.UserChatEntity userChatEntity;
  final void Function()? onTap;
  final void Function()? onLongPress;
  final bool isLoading;
  final bool isPinned;
  final bool muted;
  final bool selected;

  const ChatRoomCard({
    super.key,
    required this.isMe,
    required this.userChatEntity,
    required this.onTap,
    required this.onLongPress,
    this.isLoading = false,
    this.isPinned = false,
    this.muted = false,
    this.selected = false,
  });

  /// The picture with the contact card on tap; with the status add-on installed it gets the ring and plays a new status first.
  Widget _avatar(BuildContext context) {
    final status = chatAvatarStatusSlot.visible().firstOrNull?.builder;
    final size = status == null ? AppSize.avatarMd.w : AppSize.avatarMd.w - ChatAvatarStatus.ringSpace();
    void card() => showContactQuickView(
          context,
          name: userChatEntity.name,
          image: userChatEntity.image,
          userId: '${userChatEntity.userId}',
          hasColorName: userChatEntity.hasColorName,
          onMessage: onTap ?? () {},
        );
    final picture = UserImage(
      image: userChatEntity.image,
      displayName: userChatEntity.name,
      imageSize: size,
    );
    final shown = status == null
        ? picture
        : status.wrap(context, userId: userChatEntity.userId, avatar: picture, otherwise: card);
    final stack = SizedBox(
      height: AppSize.avatarMd.w,
      child: Stack(
        alignment: AlignmentDirectional.bottomCenter,
        children: [
          Align(alignment: AlignmentDirectional.topCenter, child: shown),
        ],
      ),
    );
    return status == null ? InkWell(onTap: card, child: stack) : stack;
  }

  @override
  Widget build(BuildContext context) {
    return ChatRowFrame(
        selected: selected,
        onTap: onTap,
        onLongPress: onLongPress,
        child: SizedBox(
          height: 70.h,
          child: Row(
            children: [
              _avatar(context),
              AppSpace.sm.wBox,
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    GradientNameText(
                      text: userChatEntity.name,
                      textStyle: chatRowNameStyle(context, unread: userChatEntity.unreadMessage != 0),
                      shimmer: userChatEntity.hasColorName,
                      width: ScreenUtil().screenWidth * 0.5,
                    ),
                    AppSpace.xs.hBox,
                    if (userChatEntity.lastMessage.receiverDeleted == true ||
                        userChatEntity.lastMessage.senderDeleted == true) ...{
                      Row(
                        mainAxisAlignment:
                            Methods.isMe('${userChatEntity.userId}')
                                ? MainAxisAlignment.end
                                : MainAxisAlignment.start,
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          if (!Methods.isMe('${userChatEntity.userId}'))
                            Icon(
                              Icons.do_disturb,
                              color: AppRole.textSecondary,
                              size: 20.h,
                            ),
                          if (!Methods.isMe('${userChatEntity.userId}'))
                            AppSpace.sm.wBox,
                          FittedBox(
                            child: !Methods.isMe('${userChatEntity.userId}')
                                ? TextWidget(
                                    ChatStrings.deletedThisMessage.tr(),
                                    style: AppText.preview(context, color: ColorManager.secondaryText),
                                  )
                                : TextWidget(
                                    ChatStrings.messageWasDeleted.tr(),
                                    style: AppText.preview(context, color: ColorManager.textPrimary),
                                  ),
                          ),
                          if (Methods.isMe('${userChatEntity.userId}')) AppSpace.sm.wBox,
                          if (Methods.isMe('${userChatEntity.userId}'))
                            Icon(
                              Icons.do_disturb,
                              color: ColorManager.iconColor,
                              size: 20.h,
                            ),
                        ],
                      ),
                    } else ...{
                      Row(
                        children: [
                          if (isMe)
                            Row(
                              children: [
                                SeenWidget(
                                  seen: userChatEntity.lastMessage.status ?? "",
                                ),
                                AppSpace.xs.wBox,
                                TextWidget(
                                  '${ChatStrings.you.tr()}: ',
                                  style: AppText.preview(context, color: ColorManager.secondaryText),
                                ),
                              ],
                            ),
                          Expanded(
                            child: MessageIconType(
                              type: userChatEntity.lastMessage.type ?? "",
                              message: userChatEntity.lastMessage.message ?? "",
                            ),
                          ),
                        ],
                      ),
                    }
                  ],
                ),
              ),
              Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  TextWidget(
                    userChatEntity.lastMessage.time ?? '',
                    isTranslate: false,
                    style: AppText.caption(context,
                        color: chatRowTimeColor(unread: userChatEntity.unreadMessage != 0, muted: muted)),
                  ),
                  if (userChatEntity.unreadMessage != 0 || isPinned) ...[
                    AppSpace.xs.hBox,
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        if (isPinned)
                          Icon(Icons.push_pin, size: 16.h, color: ColorManager.secondaryText),
                        if (isPinned && userChatEntity.unreadMessage != 0) AppSpace.xs.wBox,
                        if (userChatEntity.unreadMessage != 0)
                          ChatUnreadPill(count: userChatEntity.unreadMessage, muted: muted),
                      ],
                    ),
                  ],
                ],
              ),
            ],
          ),
        ),
    );
  }
}

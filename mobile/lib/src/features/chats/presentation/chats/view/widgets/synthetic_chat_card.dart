import 'package:general/src/features/chats/chats.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/chat_row_parts.dart';

class SyntheticChatCard extends StatelessWidget {
  final String title;
  final String subtitle;
  final String timeLabel;
  final String image;

  final String imageUrl;
  final int unread;

  final bool circledIcon;

  final IconData? icon;
  final VoidCallback onTap;

  /// A small mark after the title (the official team); the long name is what gets cut, never the mark.
  final Widget? badge;

  const SyntheticChatCard({
    super.key,
    required this.title,
    required this.subtitle,
    required this.timeLabel,
    required this.image,
    required this.onTap,
    this.imageUrl = '',
    this.unread = 0,
    this.circledIcon = false,
    this.icon,
    this.badge,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.xs.h),
      child: InkWell(
        onTap: onTap,
        borderRadius: AppRadius.sm.radius,
        child: SizedBox(
          height: 70.h,
          child: Row(
            children: [
              if (circledIcon)
                Container(
                  key: const ValueKey('chat_row_avatar'),
                  height: AppSize.avatarMd.w,
                  width: AppSize.avatarMd.w,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: AppRole.accent,
                    shape: BoxShape.circle,
                  ),
                  child: icon != null
                      ? Icon(icon, color: AppRole.onAccent, size: 32.h)
                      : Image.asset(
                          image,
                          color: AppRole.onAccent,
                          height: 32.h,
                          width: 32.h,
                        ),
                )
              else if (imageUrl.isNotEmpty)
                ClipOval(
                  child: SizedBox(
                    key: const ValueKey('chat_row_avatar'),
                    height: AppSize.avatarMd.w,
                    width: AppSize.avatarMd.w,
                    child: ImageViewWidget(url: imageUrl, boxFit: BoxFit.cover),
                  ),
                )
              else
                ClipOval(
                  child: Image.asset(
                    image,
                    key: const ValueKey('chat_row_avatar'),
                    height: AppSize.avatarMd.w,
                    width: AppSize.avatarMd.w,
                    fit: BoxFit.cover,
                  ),
                ),
              AppSpace.sm.wBox,
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: TextWidget(
                            title,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: chatRowNameStyle(context, unread: unread > 0),
                          ),
                        ),
                        if (badge != null) ...[SizedBox(width: AppSpace.xs.w), badge!],
                      ],
                    ),
                    AppSpace.xs.hBox,
                    TextWidget(
                      subtitle,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: context.bodyMedium
                          .colorExt(ColorManager.secondaryText),
                    ),
                  ],
                ),
              ),
              if (timeLabel.isNotEmpty || unread > 0)
                Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    TextWidget(
                      timeLabel,
                      isTranslate: false,
                      style: context.bodyMedium.colorExt(chatRowTimeColor(unread: unread > 0)),
                    ),
                    if (unread > 0) ...[AppSpace.xs.hBox, ChatUnreadPill(count: unread)],
                  ],
                ),
            ],
          ),
        ),
      ),
    );
  }
}

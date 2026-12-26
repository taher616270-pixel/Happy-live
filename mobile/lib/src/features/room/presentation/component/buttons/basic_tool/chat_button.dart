import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/core/base/places.dart';

import '../../../../../../core/index.dart';

class ChatButton extends StatelessWidget {
  const ChatButton({
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    // A build without the chat feature has nothing to open: no button.
    final chat = Places.entry('chats.open', 'chats');
    final unreadCount = chat?.get<ValueListenable<int>>('unreadCount');
    if (unreadCount == null) return const SizedBox.shrink();
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () {
        final open = chat
            ?.get<Future<void> Function(BuildContext, bool)>('openInbox');
        if (open == null) {
          AppToast.error(context, StringManager.someThingWentWrong.tr());
          return;
        }
        open(navKey.currentContext ?? context, true);
      },
      child: ValueListenableBuilder<int>(
        valueListenable: unreadCount,
        builder: (context, unread, _) {
          return roomPictureIcons
              ? Stack(
                  children: [
                    Image.asset(
                      RoomAssets.messageIconNew,
                      width: 36.w,
                      height: 36.h,
                      fit: BoxFit.cover,
                    ),
                    if (unread > 0)
                      Positioned(
                        right: 0.h,
                        child: Container(
                          padding: const EdgeInsets.all(AppSpace.xs),
                          decoration: const BoxDecoration(
                            shape: BoxShape.circle,
                            color: Colors.red,
                          ),
                          child: Text(
                            unread.toString(),
                            style: context.bodySmall
                                .size(8)
                                .colorExt(ColorManager.white),
                            textAlign: TextAlign.center,
                          ),
                        ),
                      )
                  ],
                )
              : CircleAvatar(
                  radius: 19.r,
                  backgroundColor: ColorManager.white.withValues(alpha: .1),
                  child: Stack(
                    children: [
                      Padding(
                        padding: EdgeInsets.zero,
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          mainAxisAlignment: MainAxisAlignment.end,
                          children: [
                            CircleAvatar(
                              radius: 19.r,
                              backgroundColor:
                                  ColorManager.white.withValues(alpha: .1),
                              child: Image.asset(
                                RoomAssets.messageIcon,
                                width: 26.w,
                                height: 26.h,
                              ),
                            ),
                          ],
                        ),
                      ),
                      if (unread > 0)
                        Positioned(
                          right: 0.h,
                          child: Container(
                            padding: const EdgeInsets.all(AppSpace.xs),
                            decoration: const BoxDecoration(
                              shape: BoxShape.circle,
                              color: Colors.red,
                            ),
                            child: Text(
                              unread.toString(),
                              style: context.bodySmall
                                  .size(8)
                                  .colorExt(ColorManager.white),
                              textAlign: TextAlign.center,
                            ),
                          ),
                        )
                    ],
                  ),
                );
        },
      ),
    );
  }
}

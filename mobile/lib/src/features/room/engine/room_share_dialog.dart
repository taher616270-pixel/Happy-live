import 'package:general/src/features/room/room_routes.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:share_plus/share_plus.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/dynamic_link_handler.dart';
import 'package:general/src/features/room/engine/models/enter_room_model.dart';
import 'package:general/src/features/room/room_colors.dart';

class RoomShareDialog extends StatelessWidget {
  const RoomShareDialog({
    super.key,
    required this.roomEntity,
  });
  final EnterRoomModel roomEntity;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 225.h,
      child: Padding(
        padding: context.paddingAll(15),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            TextWidget(
              StringManager.share.tr(),
              style: context.bodyMedium.bold
                  .size(20)
                  .colorExt(RoomColors.textTabBar),
            ),
            AppSpace.xl.hBox,
            if (Places.entries('share.send').isNotEmpty) ...[
            InkWell(
              onTap: () {
                Navigator.pushNamed(
                  context,
                  RoomRoutes.shareRoomScreenInternal,
                  arguments: roomEntity,
                );
              },
              child: Container(
                decoration: BoxDecoration(
                  borderRadius: 5.radius,
                  border: Border.all(
                    color: ColorManager.grey.withValues(alpha: 0.1),
                    width: 1.h,
                  ),
                ),
                child: Padding(
                  padding: context.paddingAll(8.0),
                  child: Row(
                    children: [
                      Container(
                        width: 45.h,
                        height: 45.h,
                        decoration: BoxDecoration(
                          color: PinnedColors.gold.withValues(alpha: 0.1),
                          borderRadius: BorderRadius.circular(AppRadius.sm.r),
                        ),
                        child: const Center(
                          child: Icon(
                            Icons.people,
                            color: PinnedColors.gold,
                          ),
                        ),
                      ),
                      AppSpace.xl.wBox,
                      Text(RoomStrings.friends.tr(),
                          style: context.bodyMedium.colorExt(PinnedColors.textPrimary)),
                      const Spacer(),
                      Icon(
                        Icons.arrow_forward_ios,
                        color: ColorManager.grey,
                        size: 16.sp,
                      ),
                    ],
                  ),
                ),
              ),
            ),
            AppSpace.lg.hBox,
            ],
            InkWell(
              onTap: () async => await shareRoomLink(context, roomEntity),
              child: Container(
                decoration: BoxDecoration(
                  borderRadius: 5.radius,
                  border: Border.all(
                    color: ColorManager.grey.withValues(alpha: 0.1),
                    width: 1.h,
                  ),
                ),
                child: Padding(
                  padding: context.paddingAll(8.0),
                  child: Row(
                    children: [
                      Container(
                        width: 45.h,
                        height: 45.h,
                        decoration: BoxDecoration(
                          color: PinnedColors.gold.withValues(alpha: 0.1),
                          borderRadius: BorderRadius.circular(AppRadius.sm.r),
                        ),
                        child: const Center(
                          child: Icon(
                            Icons.share,
                            color: PinnedColors.gold,
                          ),
                        ),
                      ),
                      AppSpace.xl.wBox,
                      Text(StringManager.more.tr(),
                          style: context.bodyMedium.colorExt(PinnedColors.textPrimary)),
                      const Spacer(),
                      Icon(
                        Icons.arrow_forward_ios,
                        color: ColorManager.grey,
                        size: 16.sp,
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The link a room/live is shared with outside the app. It is the `room_` form
/// (`room_` + base64url(JSON room id)), which `DynamicLinkHandler` opens
/// directly and which every app version in the field understands. It used to
/// be an unprefixed `path: room` envelope that no handler claimed, so the app
/// opened from WhatsApp and then did nothing (#252).
Future<String> roomShareLink(String roomId) =>
    DynamicLinkHandler.instance
        .buildShareLink('room_${DynamicLinkHandler.encodePayload(roomId)}');

Future<void> shareRoomLink(
  BuildContext context,
  EnterRoomModel room,
) async {
  try {
    final String dynamicLink = await roomShareLink(room.id.toString());

    await SharePlus.instance.share(
      ShareParams(
        uri: Uri.parse(dynamicLink),
        subject: RoomStrings.amazingRoom.tr(),
      ),
    );
  } catch (error) {
    AppToast.error(context, RoomStrings.unableToShare.tr());
  }
}

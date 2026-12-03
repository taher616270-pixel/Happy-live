import 'package:intl/intl.dart' show Bidi;
import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/public_id/public_id_view.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/features/room/room.dart';

class OwnerOfRoom extends StatelessWidget {
  final EnterRoomModel roomData;
  final String introRoom;
  final String roomImg;
  final String roomName;
  final String? specialIdImage;
  final bool? isLive;
  final ImageColorEntity? imageColorEntity;

  const OwnerOfRoom({
    required this.roomName,
    required this.roomData,
    required this.introRoom,
    required this.roomImg,
    required this.specialIdImage,
    required this.imageColorEntity,
    this.isLive = false,
    super.key,
  });
  static ValueNotifier<int> isEditRoom = ValueNotifier<int>(0);

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 165.w,
      height: 50.h,
      clipBehavior: Clip.hardEdge,
      decoration: BoxDecoration(
        color: ColorManager.black.withValues(alpha: (0.25)),
        borderRadius: BorderRadius.only(
          topLeft: 25.radiusCircular,
          bottomLeft: 25.radiusCircular,
          topRight: 25.radiusCircular,
          bottomRight: 25.radiusCircular,
        ),
      ),
      padding: EdgeInsets.only(
        right: 15.w,
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.all(AppSpace.xs),
            child: Stack(
              alignment: AlignmentDirectional.bottomEnd,
              children: [
                Container(
                  key: di<RoomStateManager>().isInAudioRoom
                      ? null
                      : RoomScreenState.seatAvatarKeys[
                          RoomData.instance.room.ownerId.toString()],
                  decoration: BoxDecoration(
                    border: Border.all(color: ColorManager.white, width: 0.4),
                    borderRadius: BorderRadius.circular(40.w * AppRadius.entityRatio),
                  ),
                  // a room's picture is a rounded square (only a person's is a circle)
                  child: EntityImage(
                    image: roomImg == ''
                        ? EndPoints.getImage(roomData.roomCover ?? "")
                        : EndPoints.getImage(roomImg),
                    name: roomName == "" ? roomData.roomName ?? "" : roomName,
                    size: 40.w,
                  ),
                ),
                // The room cover shows the room LEVEL badge only. The owner's
                // charisma badge was overlaid here too, which is wrong — charisma
                // belongs on the seat avatars, not the room cover image.
                if (roomData.roomLevelImage != '' && !(isLive ?? true))
                  ImageViewWidget(
                    url: roomData.roomLevelImage ?? '',
                    height: 20.h,
                    width: 20.w,
                    shape: BoxShape.circle,
                    boxFit: BoxFit.fill,
                  ),
              ],
            ),
          ),
          Flexible(
            child: Padding(
              padding: EdgeInsets.all(AppSpace.xs.r),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.center,
                mainAxisSize: MainAxisSize.min,
                children: [
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    // Real-time lock badge: appears the instant the room is
                    // locked and disappears when unlocked (driven by the
                    // `roomPassword` broadcast / local toggle).
                    ValueListenableBuilder<bool>(
                      valueListenable: RoomData.instance.isRoomLocked,
                      builder: (context, locked, _) => locked
                          ? Padding(
                              padding: EdgeInsets.only(right: AppSpace.xs.w),
                              child: Icon(
                                Icons.lock,
                                size: 14.sp,
                                color: ColorManager.white,
                              ),
                            )
                          : const SizedBox.shrink(),
                    ),
                    ConstrainedBox(
                      constraints: BoxConstraints(
                        maxWidth: 85.w,
                        minWidth: 10.w,
                      ),
                      child: RoomHeaderName(
                        (roomName == "" ? roomData.roomName ?? "" : roomName)
                            .sanitizedForDisplay,
                        style: context.bodyMedium.copyWith(
                            fontSize: AppText.minSize.sp,
                            fontWeight: FontWeight.w500,
                            // كان ناقص: int.parse خام على لون صاحب الغرفة —
                            // FormatException بيكسر هيدر الغرفة.
                            color: roomData.vip?.nameTint ??
                                ColorManager.white),
                      ),
                    ),
                  ],
                ),
                DecoratedIdView(
                  color: roomData.ownerImageColor?.color?.isNotEmpty == true
                      ? (roomData.ownerImageColor?.color ?? "")
                      : imageColorEntity?.color,
                  animation: roomData.ownerImageColor?.color?.isNotEmpty == true
                      ? roomData.ownerImageColor?.animation
                      : imageColorEntity?.animation,
                  textStyle: context.bodyMedium.w400
                      .colorExt(
                        Methods.safeHexColor(roomData.ownerImageColor?.color) ??
                            Methods.safeHexColor(imageColorEntity?.color) ??
                            ColorManager.white,
                      )
                      .copyWith(height: 0.1, fontSize: AppText.minSize.sp),
                  value: roomData.uidOwnerRoom ?? '',
                ),
              ],
            ),
          ),
          ),
        ],
      ),
    );
  }
}

/// The room's name on one line, read in the direction of the name itself (a Latin name in an Arabic app reads left to right, an Arabic name right
/// to left), with the dots at the end of the name: in the reader's direction a Latin name ran the other way and lost its start and kept its end.
class RoomHeaderName extends StatelessWidget {
  const RoomHeaderName(this.name, {super.key, required this.style});

  final String name;
  final TextStyle style;

  @override
  Widget build(BuildContext context) {
    return Text(
      name,
      key: const ValueKey('room_header_name'),
      maxLines: 1,
      softWrap: false,
      overflow: TextOverflow.ellipsis,
      textDirection: Bidi.detectRtlDirectionality(name) ? TextDirection.rtl : TextDirection.ltr,
      textAlign: TextAlign.start,
      style: style,
    );
  }
}

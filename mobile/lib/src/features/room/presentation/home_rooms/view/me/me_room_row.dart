import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/me/rooms_me_look.dart';
import 'package:general/src/features/room/room_strings.dart';

const double _avatarRadius = 20;

/// One room of a "me" list: its picture, its name, who is in it (the owner, with a line that says so), how many are listening, and an enter
/// button. The whole card is the touch.
class MeRoomRow extends StatelessWidget {
  const MeRoomRow({super.key, required this.room, required this.onTap});

  final RoomEntity room;
  final VoidCallback onTap;

  static const double height = 88;

  @override
  Widget build(BuildContext context) {
    final radius = RoomsMeLook.current().rowRadius;
    final owner = room.ownerName ?? '';
    // The lists answer with the owner of each room, not with who is inside it: the line names the owner as that, and never says a friend is in the room.
    final line = owner.isEmpty ? null : RoomStrings.roomOwnerLine.tr(namedArgs: {'name': owner});
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: height.h,
          padding: EdgeInsets.all(AppSpace.md.r),
          decoration: ColorManager.cardDecoration(borderRadius: BorderRadius.circular(radius.r), border: Border.all(color: AppRole.border)),
          child: Row(
            children: [
              EntityImage(image: room.cover ?? '', name: room.name, size: 64.w),
              AppSpace.md.wBox,
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Text(room.name ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(15).bold.colorExt(AppRole.textPrimary)),
                    if (line != null)
                      Row(
                        children: [
                          UserImage(shape: AvatarShape.person, image: room.ownerImage ?? '', displayName: owner, imageSize: 20.w, borderRadius: BorderRadius.circular(_avatarRadius.r)),
                          AppSpace.xs.wBox,
                          Flexible(child: Text(line, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodySmall.size(13).colorExt(AppRole.textSecondary))),
                        ],
                      ),
                    Row(
                      children: [
                        Container(key: const ValueKey('me_row_dot'), width: 8.r, height: 8.r, decoration: BoxDecoration(color: AppRole.accent, shape: BoxShape.circle)),
                        AppSpace.xs.wBox,
                        Flexible(
                          child: Text(
                            RoomStrings.listenersCount.tr(namedArgs: {'count': '${room.visitorsCount ?? 0}'}),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: context.bodySmall.size(12).colorExt(AppRole.textSecondary),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              AppSpace.md.wBox,
              Container(
                height: 36.h,
                padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: AppRole.accentSoft,
                  borderRadius: BorderRadius.circular(AppRadius.full),
                  border: Border.all(color: AppRole.accent),
                ),
                child: Text(RoomStrings.enterShort.tr(), style: context.bodyMedium.size(13).bold.colorExt(AppRole.accentText)),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

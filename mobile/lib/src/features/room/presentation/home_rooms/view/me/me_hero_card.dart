import 'dart:ui' show ImageFilter;

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/data/model/my_rooms_model.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/me/rooms_me_look.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/room_strings.dart';

/// The design's numbers of the hero card: the padding, the corner of the room picture and of the picture inside its 2 dp edge.
const double _pad = 14;

/// The hero card of the "me" tab: the user's own room (its picture blurred behind it, a dark scrim under the words) with one button that
/// enters it. A room nobody is in is opened, not entered, and is marked "my room" only.
class MeHeroCard extends StatelessWidget {
  const MeHeroCard({super.key, required this.room, required this.onEnter});

  final MyRoom room;
  final VoidCallback onEnter;

  static const double height = 188;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(RoomsMeLook.current().heroRadius.r);
    final live = room.visitorsCount > 0;
    return Padding(
      key: const ValueKey('me_hero_card'),
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      child: ClipRRect(
        borderRadius: radius,
        child: SizedBox(
          height: height.h,
          child: Stack(
            fit: StackFit.expand,
            children: [
              ImageFiltered(
                imageFilter: ImageFilter.blur(sigmaX: 14, sigmaY: 14, tileMode: TileMode.clamp),
                child: ImageViewWidget(url: room.cover, width: double.infinity, height: double.infinity, boxFit: BoxFit.cover),
              ),
              DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [AppRole.shadow(0.55), AppRole.shadow(0.35), AppRole.shadow(0.88)],
                    stops: const [0, 0.7, 1],
                  ),
                ),
              ),
              Padding(
                padding: EdgeInsets.all(_pad.r),
                child: Column(
                  children: [
                    Row(
                      children: [
                        if (live)
                          AppChip.child(
                            tone: AppChipTone.onCover,
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(RoomStrings.liveNow.tr()),
                                AppSpace.sm.wBox,
                                Container(width: 8.r, height: 8.r, decoration: BoxDecoration(color: AppRole.success, shape: BoxShape.circle)),
                              ],
                            ),
                          ),
                        const Spacer(),
                        const AppChip(label: RoomStrings.myRoomBadge, translate: true, tone: AppChipTone.onCover),
                      ],
                    ),
                    const Spacer(),
                    Row(
                      children: [
                        _RoomPicture(url: room.cover, name: room.name),
                        AppSpace.md.wBox,
                        Expanded(child: _Identity(room: room, live: live)),
                      ],
                    ),
                    const Spacer(),
                    _EnterButton(label: live ? RoomStrings.enterTheRoom : RoomStrings.openTheRoom, onTap: onEnter),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _RoomPicture extends StatelessWidget {
  const _RoomPicture({required this.url, required this.name});

  final String url;
  final String name;

  @override
  Widget build(BuildContext context) => Container(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(76.w * AppRadius.entityRatio + 2),
          border: Border.all(color: AppRole.onCover.withValues(alpha: 0.7), width: 2),
        ),
        child: EntityImage(image: url, name: name, size: 76.w),
      );
}

class _Identity extends StatelessWidget {
  const _Identity({required this.room, required this.live});

  final MyRoom room;
  final bool live;

  @override
  Widget build(BuildContext context) {
    final ink = AppRole.onCover;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(room.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(19).bold.colorExt(ink)),
        if (live) ...[
          AppSpace.xs.hBox,
          Row(
            children: [
              Flexible(
                child: Text(
                  RoomStrings.membersInRoom.tr(namedArgs: {'count': room.visitorsCount.toString()}),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: context.bodySmall.size(13).colorExt(ink),
                ),
              ),
              AppSpace.xs.wBox,
              Icon(Icons.people_outline_rounded, size: 16.r, color: ink),
              AppSpace.sm.wBox,
              MeAvatarStack(images: room.visitorsImages.take(3).toList()),
            ],
          ),
        ],
      ],
    );
  }
}

/// Up to three small avatars laid over each other (8 dp), each with a dark 2 dp edge so they read on any picture.
class MeAvatarStack extends StatelessWidget {
  const MeAvatarStack({super.key, required this.images, this.size = 24});

  final List<String> images;
  final double size;

  @override
  Widget build(BuildContext context) {
    if (images.isEmpty) return const SizedBox.shrink();
    final step = (size - 8).w;
    return SizedBox(
      width: step * (images.length - 1) + size.w,
      height: size.w,
      child: Stack(
        children: [
          for (var i = 0; i < images.length; i++)
            PositionedDirectional(
              start: step * i,
              child: Container(
                decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: AppRole.shadow(0.9), width: 2)),
                child: UserImage(shape: AvatarShape.person, image: images[i], imageSize: (size - 4).w, borderRadius: BorderRadius.circular(size.r)),
              ),
            ),
        ],
      ),
    );
  }
}

class _EnterButton extends StatelessWidget {
  const _EnterButton({required this.label, required this.onTap, this.mic = true});

  final String label;
  final VoidCallback onTap;
  final bool mic;

  @override
  Widget build(BuildContext context) {
    // White fill, a dark ink drawn from the accent family and held at 7:1 or better on that white.
    final ink = ColorManager.tintedInk(ColorManager.black, AppRole.accent, share: 0.5, over: [AppRole.onCover], minRatio: 7);
    return GestureDetector(
      key: const ValueKey('me_hero_enter'),
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Container(
        height: 40.h,
        width: double.infinity,
        decoration: BoxDecoration(color: AppRole.onCover, borderRadius: BorderRadius.circular(AppRadius.full)),
        alignment: Alignment.center,
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(label.tr(), style: context.bodyMedium.size(14).bold.colorExt(ink)),
            if (mic) ...[
              AppSpace.sm.wBox,
              Icon(Icons.mic_none_rounded, size: 18.r, color: ink),
            ],
          ],
        ),
      ),
    );
  }
}

/// The hero card of a user with no room: the accent fading to a dark surface, the rooms icon, one button that creates it.
class MeNoRoomCard extends StatelessWidget {
  const MeNoRoomCard({super.key, required this.onCreate});

  final VoidCallback onCreate;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(RoomsMeLook.current().heroRadius.r);
    final ink = AppRole.onCover;
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      child: GestureDetector(
        key: const ValueKey('my_room_create_card'),
        behavior: HitTestBehavior.opaque,
        onTap: onCreate,
        child: Container(
        padding: EdgeInsets.all(_pad.r),
        decoration: BoxDecoration(
          borderRadius: radius,
          gradient: LinearGradient(
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
            colors: [AppRole.accent, AppRole.shadow(0.92)],
          ),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                Image.asset(RoomAssets.roomsIcon, width: 64.r, height: 64.r),
                AppSpace.md.wBox,
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(RoomStrings.noRoomYet.tr(), style: context.bodyMedium.size(19).bold.colorExt(ink)),
                      AppSpace.xs.hBox,
                      Text(RoomStrings.noRoomYetSub.tr(), style: context.bodySmall.size(13).colorExt(ink)),
                    ],
                  ),
                ),
              ],
            ),
            AppSpace.md.hBox,
            _EnterButton(label: RoomStrings.createMyRoom, onTap: onCreate, mic: false),
          ],
        ),
        ),
      ),
    );
  }
}

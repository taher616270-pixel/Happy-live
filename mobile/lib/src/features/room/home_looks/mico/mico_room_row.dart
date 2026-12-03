import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_palette.dart';
import 'package:general/src/features/room/home_looks/mico/mico_grid.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_badges.dart';

/// The mico voice row (owner decision 2026-11-23, measured on the real MICO Live voice list): a wide rounded card with the square cover on the
/// leading side, the room name (with the country flag) and its description beside it, and the viewers count at the bottom, on the trailing side.
///
/// The card is a soft wash from pink to sky with dark inks, all of them the fixed mico palette ([MicoPalette]); the same in both looks. The cover is [coverFraction] of the screen width, a square. Which badges show is
/// the other cards' rule ([RoomCardBadges]); the tap is theirs too (the audio room).
class MicoRoomRow extends StatelessWidget {
  const MicoRoomRow({required this.roomEntity, this.onTap, super.key});

  final RoomEntity roomEntity;
  final VoidCallback? onTap;

  /// The cover is this part of the screen width (71 dp of 360 on the real one), and the card is the cover with [pad] around it.
  static const double coverFraction = 0.20;
  static const double pad = 6;
  static const double gapBelow = 6;
  static const double radius = 20;
  static const double coverRadius = 14;

  static double get cover => ScreenUtil().screenWidth * coverFraction;

  /// The two ends of the card: pink on the cover's side, sky on the far one (the fixed mico palette).
  static const List<Color> fills = [MicoPalette.rowPink, MicoPalette.rowSky];

  @override
  Widget build(BuildContext context) {
    final size = cover;
    return Padding(
      padding: EdgeInsetsDirectional.only(start: MicoGrid.side.w, end: MicoGrid.side.w, bottom: gapBelow.h),
      child: MultiTapCard(
        onTap: () {
          if (onTap != null) {
            onTap!();
            return;
          }
          enterAudioRoom(context, roomEntity);
        },
        child: Container(
          key: const ValueKey('mico_row_card'),
          padding: EdgeInsets.all(pad.w),
          decoration: BoxDecoration(
            gradient: LinearGradient(begin: AlignmentDirectional.centerStart, end: AlignmentDirectional.centerEnd, colors: fills),
            borderRadius: BorderRadius.circular(radius.r),
            border: Border.all(color: MicoPalette.rowEdge, width: 0.8),
          ),
          child: Row(
            children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(coverRadius.r),
                child: SizedBox.square(
                  key: const ValueKey('mico_row_cover'),
                  dimension: size,
                  child: ImageViewWidget(
                    url: (roomEntity.cover ?? '').isNotEmpty ? roomEntity.cover! : roomEntity.ownerImage ?? '',
                    boxFit: BoxFit.cover,
                    width: size,
                    displayName: roomEntity.name ?? '',
                  ),
                ),
              ),
              SizedBox(width: HomeLooksSpace.ten.w),
              Expanded(
                child: SizedBox(
                  height: size,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      SizedBox(height: HomeLooksSpace.three.h),
                      _name(),
                      if ((roomEntity.roomDescription ?? '').isNotEmpty) ...[
                        SizedBox(height: HomeLooksSpace.three.h),
                        Text(
                          roomEntity.roomDescription!,
                          key: const ValueKey('mico_row_description'),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(color: MicoPalette.rowSubtitle, fontSize: HomeLooksFont.twelve.sp),
                        ),
                      ],
                      const Spacer(),
                      _footer(),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _name() => Row(
        children: [
          PlaceView('user.flag', args: {...roomEntity.countryFlagArgs, 'width': 18.0, 'height': 14.0, 'padEnd': 4.w}),
          Expanded(
            child: Text(
              roomEntity.name ?? '',
              key: const ValueKey('mico_row_name'),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(color: MicoPalette.rowTitle, fontSize: HomeLooksFont.fifteen.sp, fontWeight: FontWeight.w600),
            ),
          ),
        ],
      );

  Widget _footer() => Row(
        children: [
          RoomCardBadges(isPassword: roomEntity.passwordStatus ?? false, badges: roomEntity.badges),
          const Spacer(),
          Text(
            '${roomEntity.visitorsCount ?? 0}',
            key: const ValueKey('mico_row_count'),
            style: TextStyle(color: MicoPalette.rowSubtitle, fontSize: HomeLooksFont.fourteen.sp, fontWeight: FontWeight.w600, fontStyle: FontStyle.italic),
          ),
          SizedBox(width: HomeLooksSpace.four.w),
          Icon(Icons.equalizer_rounded, key: const ValueKey('mico_row_bars'), color: MicoPalette.rowSubtitle, size: 16.sp),
        ],
      );
}

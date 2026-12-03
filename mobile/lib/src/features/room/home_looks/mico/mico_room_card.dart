import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_grid.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_badges.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_widgets.dart';

/// The mico room card: one near-square rounded cover with everything drawn on it - the viewers count in a dark chip at the top-start, the
/// room level at the top-end, the lock / PK badges under it, the live/party pill, agency and host avatar at the bottom-start, and the room
/// name (with the country flag) at the bottom-end.
///
/// Whether a badge shows is not this card's decision: every condition comes from [RoomCardRules] and every badge is the shared widget the other
/// cards use; only placement, size and the inks are mico's. Every colour is a panel role (the cover scrim and the ink over a cover are the
/// same in both looks), none is fixed here. The tap is the other cards' tap: the audio room unless the list passes its own handler.
class MicoRoomCard extends StatelessWidget {
  const MicoRoomCard({
    required this.roomEntity,
    this.onTap,
    this.isShowSVGA = false,
    this.rank,
    super.key,
  });

  final RoomEntity roomEntity;

  /// The decorative animated frame that overhangs the tile (the podium), opt-in per call site.
  final bool isShowSVGA;

  /// 1-based position, so the first three wear their own frames.
  final int? rank;

  final VoidCallback? onTap;

  /// The ink of the live / party pill: the ink the panel gives text over the accent, held readable on both ends of the pill (accent, its edge).
  static Color get statusInk => ColorManager.readableInk(AppRole.onAccent, pillFills);

  /// The pill is the plain accent; it only runs down to the accent's edge when the two are far enough apart to read as a gradient (a colour
  /// difference of 12 or more makes a flat colour the better pill: a white accent against its grey edge came out like chrome).
  static List<Color> get pillFills =>
      ColorManager.colorDistance(AppRole.accent, AppRole.primaryEdge) < 12 ? [AppRole.accent, AppRole.primaryEdge] : [AppRole.accent];

  @override
  Widget build(BuildContext context) {
    // 2-col grid: the tile width feeds the decoder so the cover does not decode at full size.
    final coverDecodeWidth = (ScreenUtil().screenWidth - (2 * MicoGrid.side + MicoGrid.gap).w) / 2;
    // The frame lands exactly where the name and the badges sit, so the bottom row is lifted when the tile wears one.
    final bottomInset = (isShowSVGA ? 26 : 8).h;

    return MultiTapCard(
      onTap: () {
        if (onTap != null) {
          onTap!();
          return;
        }
        enterAudioRoom(context, roomEntity);
      },
      child: _wrapWithFrame(
        ClipRRect(
          borderRadius: 20.radius,
          child: Stack(
            fit: StackFit.expand,
            children: [
              ImageViewWidget(
                url: (roomEntity.cover ?? '').isNotEmpty ? roomEntity.cover! : roomEntity.ownerImage ?? '',
                boxFit: BoxFit.cover,
                width: coverDecodeWidth,
                displayName: roomEntity.name ?? '',
              ),
              // The floor the name and the badges sit on, so they stay legible over a bright photo; it grows with the lift.
              Positioned(
                key: const ValueKey('mico_scrim'),
                bottom: 0,
                left: 0,
                right: 0,
                child: Container(
                  height: 62.h + (isShowSVGA ? 18.h : 0),
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.bottomCenter,
                      end: Alignment.topCenter,
                      colors: [AppRole.shadow(0.62), ColorManager.transparent],
                    ),
                  ),
                ),
              ),
              PositionedDirectional(
                top: 8.h,
                start: 8.w,
                child: _ViewersChip(key: const ValueKey('mico_viewers'), count: roomEntity.visitorsCount ?? 0),
              ),
              if (RoomCardRules.hasLevelImage(roomEntity))
                PositionedDirectional(
                  key: const ValueKey('mico_level'),
                  top: 8.h,
                  end: 8.w,
                  child: RoomLevelBadge(
                    levelImage: roomEntity.roomLevelImage,
                    width: 34.w,
                    height: 22.h,
                    boxFit: BoxFit.contain,
                  ),
                ),
              PositionedDirectional(
                key: const ValueKey('mico_lock'),
                top: 34.h,
                end: 8.w,
                child: RoomCardBadges(
                  isPassword: roomEntity.passwordStatus ?? false,
                  badges: roomEntity.badges,
                ),
              ),
              // The badges take what they need. A room with an agency badge and an owner avatar has ~112 dp of badges, which leaves a name nothing of a
              // 157 dp tile: it goes on its own line above them (a fixed 76 dp gap before the name put the agency badge and the avatar on top of it).
              // Every other room keeps the name beside the badges, as before.
              PositionedDirectional(
                bottom: bottomInset,
                start: 8.w,
                end: 8.w,
                child: _bottom(),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _badges() => Row(
        key: const ValueKey('mico_bottom_start'),
        mainAxisSize: MainAxisSize.min,
        children: [
          RoomStreamTypeBadge(
            room: roomEntity,
            background: pillFills.length == 1 ? pillFills.first : null,
            gradientColors: pillFills.length == 1 ? null : pillFills,
            ink: statusInk,
            fontSize: HomeLooksFont.ten.sp,
            iconSize: 11.sp,
          ),
          if (RoomCardRules.showAgency(roomEntity)) ...[
            SizedBox(width: HomeLooksSpace.four.w),
            Flexible(child: RoomAgencyBadge(room: roomEntity, maxWidth: 72.w, iconSize: 12.w)),
          ],
          if (RoomCardRules.showOwnerAvatar(roomEntity)) ...[
            SizedBox(width: HomeLooksSpace.four.w),
            RoomOwnerAvatar(room: roomEntity, size: 20.w),
          ],
        ],
      );

  Widget _name() => Row(
        key: const ValueKey('mico_bottom_end'),
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          PlaceView('user.flag', args: {...roomEntity.countryFlagArgs, 'width': 18.0, 'height': 14.0, 'padEnd': 4.w}),
          Flexible(
            child: Text(
              roomEntity.name ?? '',
              key: const ValueKey('mico_name'),
              textAlign: TextAlign.end,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: AppRole.onCover,
                fontSize: HomeLooksFont.twelve.sp,
                fontWeight: FontWeight.w700,
                shadows: [Shadow(blurRadius: 3, color: AppRole.shadow(0.6))],
              ),
            ),
          ),
        ],
      );

  Widget _bottom() {
    if (RoomCardRules.showAgency(roomEntity)) {
      return Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _name(),
          SizedBox(height: HomeLooksSpace.four.h),
          Align(alignment: AlignmentDirectional.centerStart, child: _badges()),
        ],
      );
    }
    return Row(
      children: [
        _badges(),
        SizedBox(width: HomeLooksSpace.four.w),
        Expanded(child: _name()),
      ],
    );
  }

  Widget _wrapWithFrame(Widget card) {
    if (!isShowSVGA) return card;
    return Stack(clipBehavior: Clip.none, children: [card, RoomCardSvgaRing(place: rank)]);
  }
}

class _ViewersChip extends StatelessWidget {
  const _ViewersChip({super.key, required this.count});

  final int count;

  /// The chip sits on a photo whose brightness is unknowable: the cover scrim and the ink over a cover, the same in both looks.
  @override
  Widget build(BuildContext context) {
    final shadows = [Shadow(blurRadius: 2, color: AppRole.shadow(0.7))];
    return Container(
      padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.seven.w, vertical: HomeLooksSpace.three.h),
      decoration: BoxDecoration(
        color: AppRole.coverScrim,
        borderRadius: 12.radius,
        border: Border.all(color: AppRole.coverScrimBorder, width: 0.6),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.remove_red_eye_outlined, color: AppRole.onCover, size: 12.sp, shadows: shadows),
          SizedBox(width: HomeLooksSpace.three.w),
          Text(
            '$count',
            style: TextStyle(color: AppRole.onCover, fontSize: HomeLooksFont.eleven.sp, fontWeight: FontWeight.w700, shadows: shadows),
          ),
        ],
      ),
    );
  }
}

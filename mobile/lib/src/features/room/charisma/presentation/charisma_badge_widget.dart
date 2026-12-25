import 'dart:math' as math;

import 'package:general/src/features/room/charisma/charizma_config.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/charisma/presentation/charisma_visibility.dart';
import 'package:general/src/features/room/charisma/presentation/bloc/charisma_bloc.dart';
import 'package:general/src/features/room/presentation/component/seat_config/arc_container_widget.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_metrics.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_role_mark.dart';
import 'package:general/src/features/room/room.dart';
import 'package:collection/collection.dart';

/// Charisma badge shown over an avatar (seat avatars and the room-owner header).
///
/// Single source of truth for the badge so the seat avatar and the host header
/// render identical badges: it reads [CharismaBloc] keyed by [userId], gated by
/// [RoomData.isCharismaVisible], and shows the tier image (when
/// [charismaBadgeEnabled.value]) or the legacy heart badge as fallback.
class CharismaBadge extends StatelessWidget {
  final String userId;
  final double imageSize;

  /// `true` draws the heart as a small pill, for a seat that stacks the badge
  /// under the name (`AppRoomSpec.seatNameThenCharisma`). `false` draws the
  /// arc that hugs the face's lower edge. Either way the badge is laid out in
  /// normal flow; the seat decides where it goes.
  final bool stacked;

  /// The party seat's capsule (see [RoomSeatContext.party]).
  final bool party;

  /// The party capsule of a dense mode: 4 dp of padding and 2 dp before the count (see [RoomSeatContext.compact]).
  final bool compact;

  /// The width the seat has for the level picture (see [RoomSeatContext.levelWidth]); null takes it from the face.
  final double? levelWidth;

  const CharismaBadge({
    super.key,
    required this.userId,
    required this.imageSize,
    this.stacked = false,
    this.party = false,
    this.compact = false,
    this.levelWidth,
  });

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: CharismaVisibility.visible,
      builder: (context, value, _) {
        // the charisma is the room's setting: closed, no seat shows it
        if (!value) return const SizedBox();

        return BlocSelector<
          CharismaBloc,
          CharismaState,
          ({String total, String? levelImage})
        >(
          bloc: di<CharismaBloc>(),
          selector: (state) {
            final userData = state.data?.firstWhereOrNull(
              (element) => element.userId.toString() == userId,
            );
            // (F) Badge tier keys off the PRECISE integer carried in the frame
            // (total_value), not a lossy reverse of the abbreviated string — so
            // the tier no longer flickers near a threshold after a round-trip.
            final points = userData?.totalValue ?? 0;
            // a narrow seat writes 12.5K where the others write 12,500
            final total = levelWidth == null ? userData?.total ?? "0" : AppNum.adaptive(points, tight: true);
            final levelImage =
                charismaBadgeEnabled.value
                    ? CharismaBloc.getLevelImage(points)
                    : null;
            return (total: total, levelImage: levelImage);
          },
          builder: (context, data) {
            final m = SeatMetrics.forAvatar(imageSize);
            final count = Text(
              data.total,
              maxLines: 1,
              style: context.bodyMedium
                  .copyWith(fontSize: levelWidth == null ? m.charismaFont : math.max(m.charismaFont, levelWidth! * _levelCountSize))
                  .w600
                  .colorExt(SeatRoleColors.capsuleCount)
                  .copyWith(height: 1),
            );
            final levelImage = data.levelImage;
            if (levelImage != null && levelImage.isNotEmpty) {
              return _levelBadge(m, levelImage, count);
            }
            if (stacked && party) return _partyCapsule(context, data.total);
            return stacked ? _heartPill(m, count) : _heartArc(m, count);
          },
        );
      },
    );
  }

  /// The tier image with the count on it, one compact line tall so it fits
  /// under a name or on the face's lower edge without reaching the name.
  Widget _levelBadge(SeatMetrics m, String levelImage, Widget count) {
    final own = levelWidth;
    final width = own ?? imageSize * 1.1;
    final height = own == null ? m.charismaStackedHeight : _capsuleHeight;
    return SizedBox(
      key: const ValueKey('charismaLevelBadge'),
      width: width,
      height: height,
      child: Stack(
        alignment: Alignment.center,
        children: [
          ImageViewWidget(
            url: levelImage,
            skipLoadingPlaceholder: true,
            height: height,
            width: width,
            boxFit: BoxFit.contain,
          ),
          // a seat that gives the picture its width is a narrow one: a count too long for the plain middle of the picture shrinks
          own == null ? count : SizedBox(width: own * _levelCountShare, child: FittedBox(fit: BoxFit.scaleDown, child: count)),
        ],
      ),
    );
  }

  /// The party seat's capsule under the name: 16 high, black at 42%, a pink heart and the count in 12 sp (the kit's smallest text), laid left to right whatever the
  /// language, as the count is a number.
  Widget _partyCapsule(BuildContext context, String total) {
    return Directionality(
      textDirection: TextDirection.ltr,
      child: Container(
        key: const ValueKey('charismaPartyCapsule'),
        height: _capsuleHeight,
        padding: EdgeInsets.symmetric(horizontal: compact ? 4 : 6), // ui-kit-ok badge geometry: the capsule's own 6 dp (4 in a dense mode)
        decoration: BoxDecoration(color: SeatRoleColors.capsuleFill, borderRadius: BorderRadius.circular(_capsuleHeight)),
        // a count too long for the seat shrinks to fit instead of overflowing
        child: FittedBox(
          fit: BoxFit.scaleDown,
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(Icons.favorite, size: 9, color: SeatRoleColors.capsuleHeart), // ui-kit-ok badge geometry
              SizedBox(width: compact ? 2 : 3), // ui-kit-ok badge geometry
              Text(
                total,
                maxLines: 1,
                style: context.bodyMedium.copyWith(fontSize: _capsuleFont, height: 1).w700.colorExt(SeatRoleColors.capsuleCount),
              ),
            ],
          ),
        ),
      ),
    );
  }

  static const Color _heart = ColorManager.redIcons;
  static const double _capsuleHeight = 16;
  static const double _capsuleFont = 12;

  /// The middle of the level picture that holds the count, clear of its heart and of what it has at its other end.
  static const double _levelCountShare = 0.52;

  /// The count's font as a share of the picture's width: what it is on the other seats.
  static const double _levelCountSize = 0.17;

  /// Stacked look: a small pill under the name.
  Widget _heartPill(SeatMetrics m, Widget count) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: m.charismaGap * 2, vertical: 1), // ui-kit-ok badge geometry: 1px optical padding
      decoration: BoxDecoration(
        color: ColorManager.black.withValues(alpha: 0.35),
        borderRadius: BorderRadius.circular(m.charismaFont),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            Icons.favorite,
            color: _heart,
            size: m.charismaIcon,
          ),
          SizedBox(width: m.charismaGap),
          count,
        ],
      ),
    );
  }

  /// Base look: the arc that hugs the face's lower edge.
  Widget _heartArc(SeatMetrics m, Widget count) {
    return CustomPaint(
      painter: ArcContainerPainter(
        backgroundColor: ColorManager.black.withValues(alpha: 0.6),
      ),
      child: SizedBox(
        width: imageSize * 0.9,
        child: Padding(
          padding: const EdgeInsets.only(top: 6, bottom: 2), // ui-kit-ok badge geometry: optical padding
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(
                Icons.favorite,
                color: _heart,
                size: m.charismaIcon,
              ),
              SizedBox(width: m.charismaGap),
              Flexible(child: count),
            ],
          ),
        ),
      ),
    );
  }
}

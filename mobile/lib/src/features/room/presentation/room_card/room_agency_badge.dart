import 'package:general/src/features/room/presentation/room_card/room_card_rules.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_assets.dart';

/// Agency chip of a room card.
///
/// Shows the agency's name, and NOTHING when the room has no agency — Naqi
/// used to print the translated "No Agency" placeholder on every independent
/// room, which is noise on a card that has ~100 logical pixels of width.
///
/// Chrome (colours, icon size, radius) is per-theme; presence is not.
class RoomAgencyBadge extends StatelessWidget {
  final RoomEntity room;
  final Color? background;
  final Color? borderColor;
  final TextStyle? textStyle;
  final double maxWidth;
  final double iconSize;
  final EdgeInsetsGeometry? padding;
  final double radius;

  const RoomAgencyBadge({
    super.key,
    required this.room,
    this.background,
    this.borderColor,
    this.textStyle,
    this.maxWidth = 80,
    this.iconSize = 14,
    this.padding,
    this.radius = 20,
  });

  @override
  Widget build(BuildContext context) {
    if (!RoomCardRules.showAgency(room)) return const SizedBox.shrink();

    final border = borderColor;
    return Container(
      decoration: BoxDecoration(
        color: background ?? ColorManager.black.withValues(alpha: 0.4),
        borderRadius: BorderRadius.circular(radius),
        border: border == null ? null : Border.all(color: border, width: 0.5),
      ),
      padding: padding ?? EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Flexible(
            child: ConstrainedBox(
              constraints: BoxConstraints(maxWidth: maxWidth),
              child: TextWidget(
                room.agency!.name,
                style:
                    textStyle ??
                    TextStyle(
                      color: ColorManager.onDark,
                      fontSize: AppText.minSize.sp,
                      fontWeight: FontWeight.w500,
                    ),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ),
          ),
          AppSpace.xs.wBox,
          Image.asset(
            RoomAssets.usersIcon24,
            color: ColorManager.onDark,
            width: iconSize,
            height: iconSize,
          ),
        ],
      ),
    );
  }
}

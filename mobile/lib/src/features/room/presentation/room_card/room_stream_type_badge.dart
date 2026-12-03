import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_rules.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/index.dart';

/// "Live" / "Party" pill. One decision (`streamType == 'live'`) and one pair
/// of labels for all four themes; the pill's colour, icon and size stay
/// per-theme.
class RoomStreamTypeBadge extends StatelessWidget {
  final RoomEntity room;

  /// Flat background. Ignored when [gradientColors] is given.
  final Color? background;
  final List<Color>? gradientColors;

  /// Asri marks the pill with a party emoji instead of a material icon.
  final bool useEmoji;

  /// The ink of the icon and the label. Null = white, the ink of the fixed dark pill; a pill painted from the panel's colours hands the ink that reads on it.
  final Color? ink;

  final double fontSize;
  final double iconSize;
  final double radius;
  final EdgeInsetsGeometry? padding;

  const RoomStreamTypeBadge({
    super.key,
    required this.room,
    this.background,
    this.gradientColors,
    this.useEmoji = false,
    this.ink,
    this.fontSize = 10,
    this.iconSize = 11,
    this.radius = 12,
    this.padding,
  });

  @override
  Widget build(BuildContext context) {
    final isLive = RoomCardRules.isLive(room);
    final label = isLive ? RoomStrings.live.tr() : RoomCardRules.voiceRoomLabel(room);
    final gradient = gradientColors;

    return Container(
      padding: padding ?? EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
      decoration: BoxDecoration(
        color:
            gradient == null
                ? (background ?? ColorManager.black.withValues(alpha: 0.45))
                : null,
        gradient: gradient == null ? null : LinearGradient(colors: gradient),
        borderRadius: BorderRadius.circular(radius),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (useEmoji)
            Text('🎉', style: TextStyle(fontSize: fontSize))
          else
            Icon(
              isLive ? Icons.videocam_rounded : Icons.mic_rounded,
              // On a FIXED coloured pill it stays light whatever the admin text palette is; on a pill of the panel's colours it is [ink].
              color: ink ?? ColorManager.white,
              size: iconSize,
            ),
          AppSpace.xs.wBox,
          Text(
            label,
            style: TextStyle(
              color: ink ?? ColorManager.white,
              fontSize: fontSize,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_slots.dart';

/// The badges on a room card: the lock, then every badge a feature put on this room
/// ([RoomCardBadge]; the PK mark is the PK's own).
class RoomCardBadges extends StatelessWidget {
  final bool isPassword;

  /// Ids of the feature badges the room carries ([RoomCardBadge]).
  final Set<String> badges;

  const RoomCardBadges({
    super.key,
    required this.isPassword,
    required this.badges,
  });

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (isPassword) ...[
          Container(
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: ColorManager.black.withValues(alpha: 0.55),
            ),
            padding: context.paddingAll(5),
            child: Icon(
              Icons.lock,
              color: ColorManager.white,
              size: 18.h,
            ),
          ),
          AppSpace.xs.wBox,
        ],
        for (final badge in roomCardBadgesToDraw(badges)) badge.builder(context),
      ],
    );
  }
}

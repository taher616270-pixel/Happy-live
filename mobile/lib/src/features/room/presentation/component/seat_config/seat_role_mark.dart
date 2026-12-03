import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_metrics.dart';
import 'package:general/src/features/room/room.dart';

/// What a seated person is in the room, as the seat says it beside their name: the owner (a house) or an admin (a blue person). Said by shape as well as colour,
/// and to a screen reader by [label].
enum SeatRole { owner, admin }

/// The constant colours of the party seat's marks (the same values the Stream kit uses, so the two products draw one seat): the house on gold, the person on blue.
abstract final class SeatRoleColors {
  const SeatRoleColors._();

  static Color get ownerDisc => Methods.safeHexColor('#FFB300') ?? ColorManager.primary;
  static Color get ownerGlyph => Methods.safeHexColor('#2B1A00') ?? ColorManager.black;
  static Color get adminDisc => Methods.safeHexColor('#2962FF') ?? ColorManager.primary;
  static Color get adminGlyph => ColorManager.white;
  static Color get muteDisc => Methods.safeHexColor('#D93025') ?? ColorManager.redIcons;

  /// The charisma capsule of the party seat (laid under the name by the charisma feature): black at 42%, a pink heart, the count in white.
  static Color get capsuleFill => ColorManager.black.withValues(alpha: 0.42);
  static Color get capsuleHeart => Methods.safeHexColor('#FC79AD') ?? ColorManager.redIcons;
  static Color get capsuleCount => ColorManager.onDark;
}

/// The role of [userId] in the room now: the owner first, then an admin; `null` for anyone else.
SeatRole? seatRoleOf(String userId) {
  if (userId.isEmpty) return null;
  final data = RoomData.instance;
  final ownerId = data.roomOrNull?.ownerId;
  if (ownerId != null && ownerId.toString() == userId) return SeatRole.owner;
  if (data.adminsInRoom.containsKey(userId)) return SeatRole.admin;
  return null;
}

/// The small disc beside a seat's name: a house on gold for the owner, a person on blue for an admin.
class SeatRoleMark extends StatelessWidget {
  const SeatRoleMark({super.key, required this.role, required this.size});

  final SeatRole role;

  /// The disc's diameter, device-real px (a seat's sizes are already scaled).
  final double size;

  @override
  Widget build(BuildContext context) {
    final owner = role == SeatRole.owner;
    return Semantics(
      label: (owner ? SeatRoleLabels.owner : SeatRoleLabels.admin).tr(),
      child: ExcludeSemantics(
        child: Container(
          key: ValueKey(owner ? 'seatRoleOwner' : 'seatRoleAdmin'),
          width: size,
          height: size,
          decoration: BoxDecoration(color: owner ? SeatRoleColors.ownerDisc : SeatRoleColors.adminDisc, shape: BoxShape.circle),
          child: Icon(
            owner ? Icons.home_rounded : Icons.person_rounded,
            size: size * (owner ? 0.72 : 0.64),
            color: owner ? SeatRoleColors.ownerGlyph : SeatRoleColors.adminGlyph,
          ),
        ),
      ),
    );
  }
}

/// The type of the line under a seat's face on the party look: the number of an empty or locked seat, and «Host». The name's size and weight, white, with the
/// shadow that reads on any room background.
TextStyle partySeatLabelStyle(BuildContext context, SeatMetrics m, double fontStep) {
  return context.bodyMedium
      .copyWith(
        fontSize: m.nameFont + fontStep,
        height: SeatMetrics.nameLineHeight,
        shadows: [
          Shadow(color: ColorManager.black.withValues(alpha: 0.9), blurRadius: 1),
          Shadow(color: ColorManager.black.withValues(alpha: 0.7), blurRadius: 4),
        ],
      )
      .w600
      .colorExt(ColorManager.onDark);
}

/// The words a screen reader says for the marks (translation keys; the caller does `.tr()`).
abstract final class SeatRoleLabels {
  const SeatRoleLabels._();

  static const String owner = "Owner";
  static const String admin = "Admin";
}

import 'package:general/src/features/room/presentation/room_card/room_card_rules.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/index.dart';

/// Circular avatar of the room's owner/host. Falls back to the owner's
/// initials (never the brand logo) through [ImageViewWidget.displayName].
class RoomOwnerAvatar extends StatelessWidget {
  final RoomEntity room;
  final double size;
  final Color? borderColor;

  const RoomOwnerAvatar({
    super.key,
    required this.room,
    this.size = 24,
    this.borderColor,
  });

  @override
  Widget build(BuildContext context) {
    if (!RoomCardRules.showOwnerAvatar(room)) return const SizedBox.shrink();
    final border = borderColor;
    return ImageViewWidget(
      url: room.ownerImage ?? '',
      displayName: room.ownerName ?? '',
      boxFit: BoxFit.cover,
      width: size,
      height: size,
      shape: BoxShape.circle,
      border: border == null ? null : Border.all(color: border, width: 1),
    );
  }
}

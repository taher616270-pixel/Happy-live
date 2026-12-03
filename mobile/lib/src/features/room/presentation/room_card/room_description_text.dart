import 'package:flutter/widgets.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_rules.dart';

/// One-line room description. Direction is left to the framework: a room
/// called "Chill Lounge" must not be laid out right-to-left because the app
/// happens to be in Arabic (owner report: Asri pinned rtl on the name and
/// the intro, so every latin room name rendered mirrored).
class RoomDescriptionText extends StatelessWidget {
  final RoomEntity room;
  final TextStyle? style;
  final int maxLines;
  final TextAlign? textAlign;

  const RoomDescriptionText({
    super.key,
    required this.room,
    this.style,
    this.maxLines = 1,
    this.textAlign,
  });

  @override
  Widget build(BuildContext context) {
    if (!RoomCardRules.showDescription(room)) return const SizedBox.shrink();
    return Text(
      room.roomDescription!,
      style: style,
      maxLines: maxLines,
      overflow: TextOverflow.ellipsis,
      textAlign: textAlign,
    );
  }
}

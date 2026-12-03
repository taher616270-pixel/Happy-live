import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/mic_image_store.dart';
import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/seat_config/empty_seat_widget.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_metrics.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_role_mark.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_room_spec.dart';
import 'package:general/src/features/room/app_room_spec.dart';

class LockedSeatWidget extends StatelessWidget {
  final int index;

  /// The full seat slot size provided by the audio-room kit. The icon is sized
  /// to [SeatMetrics.avatar] — the SAME shared source the occupied avatar and
  /// the empty seat use — so all seat states match exactly, and leave room for
  /// the index label so the column never overflows the tight square the kit lays
  /// the seat out in.
  final double size;

  /// `null` ⇒ [seatRoomSpec], the live variant's room look.
  final AppRoomSpec? roomSpec;

  const LockedSeatWidget({
    super.key,
    required this.index,
    required this.size,
    this.roomSpec,
  });

  @override
  Widget build(BuildContext context) {
    final look = roomSpec == null ? roomSeatLookNow() : null;
    if (look != null) return look.locked(context, index: index);
    final spec = roomSpec ?? seatRoomSpec();
    final m = SeatMetrics.forRoomSeat(size, scale: spec.seatScale);
    // Mirrors EmptySeat: cap the icon at the shared avatar size but let it
    // shrink in a tight slot so the column never overflows the square.
    return SeatFaceWithIndex(
      metrics: m,
      stacked: spec.seatNameThenCharisma,
      party: spec.seatRoles,
      face: Container(
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: ColorManager.white.withValues(alpha: 0.4),
        ),
        child: ValueListenableBuilder<int>(
          valueListenable: MicImageStore.roomSeatRevision,
          builder: (context, _, __) {
            final path = MicImageStore.seatPathFor(MicSide.close);
            return path != null
                ? Image.file(File(path), fit: BoxFit.cover)
                : Image.asset(
                    RoomAssets.lockSeat,
                    color: ColorManager.white.withValues(alpha: 0.5),
                  );
          },
        ),
      ),
      label: Text(
        "${index + 1}",
        textAlign: TextAlign.center,
        style: spec.seatRoles
            ? partySeatLabelStyle(context, m, spec.seatNameFontStep)
            : context.bodyMedium
                .copyWith(fontSize: m.indexFont)
                .w400
                .colorExt(ColorManager.white),
      ),
    );
  }
}

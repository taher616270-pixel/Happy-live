import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/mic_image_store.dart';
import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_role_mark.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_room_spec.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/app_room_spec.dart';

/// The words of the empty seat (translation keys; the caller does `.tr()`).
abstract final class EmptySeatStrings {
  const EmptySeatStrings._();

  static const String host = "Host";
}

/// The width of the two rings around an empty seat (dp).
abstract final class EmptySeatRing {
  const EmptySeatRing._();

  static const double inner = 1.0;
  static const double outer = 1.5;
}

class EmptySeat extends StatelessWidget {
  final int index;

  /// The full seat slot size provided by the audio-room kit. The image is sized
  /// to [SeatMetrics.avatar] — the SAME shared source the occupied avatar and
  /// the locked seat use — so all seat states match exactly. It is wrapped in
  /// [Flexible] so it shrinks when the slot is too small (e.g. seat8 mode) to
  /// leave room for the index label — otherwise the column overflows the tight
  /// square the kit lays the seat out in.
  final double size;

  /// `null` ⇒ [seatRoomSpec], the live variant's room look.
  final AppRoomSpec? roomSpec;

  const EmptySeat({
    super.key,
    required this.index,
    required this.size,
    this.roomSpec,
  });

  @override
  Widget build(BuildContext context) {
    final look = roomSpec == null ? roomSeatLookNow() : null;
    if (look != null) return look.empty(context, index: index);
    final spec = roomSpec ?? seatRoomSpec();
    final m = SeatMetrics.forRoomSeat(size, scale: spec.seatScale);
    // The party seat: the owner's chair (the first seat) says «Host» but wears the same seat as the others (no seat picture of its own); every other empty seat says its number in the name's type.
    final isHost = spec.seatRoles && index == 0;
    final faces = roomEmptySeatFaceSlot.visible();
    return ListenableBuilder(
      listenable: Listenable.merge([for (final f in faces) f.builder.listenable]),
      builder: (context, _) {
        Widget? face;
        for (final f in faces) {
          face = f.builder.face(context, index);
          if (face != null) break;
        }
        face ??= ValueListenableBuilder<int>(
          valueListenable: MicImageStore.roomSeatRevision,
          builder: (context, _, __) {
            final path = MicImageStore.seatPathFor(MicSide.open);
            // The seat picture that ships with the app is a see-through white: on a light room colour it vanished, so it wears a light ring inside a dark one
            // (it reads on a light and on a dark background). An uploaded picture has its own design and its own frame: no ring on it.
            final ring = path == null;
            return Container(
              key: const ValueKey('emptySeatFace'),
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: ColorManager.onDark.withValues(alpha: 0.4),
                border: ring ? Border.all(color: ColorManager.onDark.withValues(alpha: 0.9), width: EmptySeatRing.inner) : null,
                boxShadow: ring ? [BoxShadow(color: ColorManager.black.withValues(alpha: 0.5), spreadRadius: EmptySeatRing.outer)] : null,
              ),
              child: path != null
                  ? Image.file(File(path), fit: BoxFit.cover)
                  : Image.asset(
                      RoomAssets.seat,
                      color: ColorManager.onDark.withValues(alpha: 0.5),
                    ),
            );
          },
        );
        return SeatFaceWithIndex(
          metrics: m,
          stacked: spec.seatNameThenCharisma,
          party: spec.seatRoles,
          face: face,
          label: !spec.showSeatNames
              ? const SizedBox.shrink()
              : spec.seatRoles
                  ? Text(
                      isHost ? EmptySeatStrings.host.tr() : "${index + 1}",
                      key: ValueKey(isHost ? 'seatHostLabel' : 'seatNumber'),
                      textAlign: TextAlign.center,
                      maxLines: 1,
                      style: partySeatLabelStyle(context, m, spec.seatNameFontStep),
                    )
                  : Text(
                      "${index + 1}",
                      textAlign: TextAlign.center,
                      style: context.bodyMedium
                          .copyWith(fontSize: m.indexFont)
                          .w400
                          .colorExt(ColorManager.onDark),
                    ),
        );
      },
    );
  }
}

/// An empty/locked seat: its circle [face] and the seat-number [label] under
/// it.
///
/// Base look: a bottom-aligned column whose circle shrinks in a tight slot.
/// Stacked look (`AppRoomSpec.seatNameThenCharisma`): the circle is centred in
/// the slot exactly where an occupied seat's avatar sits, and the number hangs
/// under it where that avatar's name goes — so a row of mixed seats lines up.
class SeatFaceWithIndex extends StatelessWidget {
  final SeatMetrics metrics;
  final bool stacked;

  /// The party seat: the label hangs 6 dp under the circle (2 at least in a small seat), in a line of a fixed 16 dp.
  final bool party;
  final Widget face;
  final Widget label;

  const SeatFaceWithIndex({
    super.key,
    required this.metrics,
    required this.stacked,
    this.party = false,
    required this.face,
    required this.label,
  });

  @override
  Widget build(BuildContext context) {
    final m = metrics;
    if (stacked) {
      return Stack(
        clipBehavior: Clip.none,
        children: [
          Center(
            child: SizedBox(width: m.avatar, height: m.avatar, child: face),
          ),
          Positioned(
            top: (m.seat + m.avatar) / 2 + m.labelGapFor(party: party),
            left: 0,
            right: 0,
            child: party ? SizedBox(height: SeatMetrics.partyLineHeight, child: Center(child: label)) : label,
          ),
        ],
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.center,
      mainAxisAlignment: MainAxisAlignment.end,
      children: [
        Flexible(
          child: AspectRatio(
            aspectRatio: 1,
            child: SizedBox(width: m.avatar, height: m.avatar, child: face),
          ),
        ),
        label,
      ],
    );
  }
}

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/room_header/room_header.dart';
import 'package:general/src/features/room/presentation/component/seat_config/empty_seat_widget.dart';
import 'package:general/src/features/room/presentation/component/widgets/room_background.dart';
import 'package:general/src/features/room/presentation/engine_state/room_engine_state.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart';

/// What the room draws over the kit's connecting skeleton when the engine could not be reached: the room itself (its background, its empty
/// seats in the mode's own layout), a clear message with a try-again button, and the bottom bar. The kit draws none of this (its room body, with
/// the bar, waits for the engine's token), and it is the Stream team's, so the room answers in its own layer.
class RoomEngineOverlay extends StatelessWidget {
  const RoomEngineOverlay({
    super.key,
    required this.state,
    required this.mode,
    required this.topOffset,
    required this.onRetry,
    required this.bottomBar,
  });

  final RoomEngineState state;

  /// The mode the room entered with; null draws no seats.
  final UTDRoomMode? mode;

  /// Where the kit's header ends. Kept for the caller; the overlay no longer sizes itself by it (see build: the
  /// fallback value is shorter than the header and clipped it), it lays the header out at its natural height instead.
  final double Function() topOffset;
  final VoidCallback onRetry;

  /// The bar of the room without the engine (it never touches the engine).
  final Widget bottomBar;

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: state,
      builder: (context, _) {
        // Failed, or asked again and still connecting: the room's own layer stays up while the engine is tried again, so the screen never drops to
        // the kit's grey connecting skeleton (empty circles, no bar) between the failure and the connect.
        final retrying = state.status == RoomEngineStatus.connecting && state.attempt > 0;
        // The first connect, before the kit's body is up: the room is already on screen from the card's data (its background, the empty seats in
        // the mode's layout, the bar), instead of the kit's grey skeleton, until the token brings the people.
        final instant = state.status == RoomEngineStatus.connecting && !state.bodyShown && state.attempt == 0;
        if (state.status != RoomEngineStatus.failed && !retrying && !instant) return const SizedBox.shrink();
        // A Material of its own: this layer is laid over the kit's body outside any page, and a Text with no Material above it falls back to the
        // framework's debug style (a huge yellow-underlined line), which is what the bottom bar's message box showed.
        // The kit draws the header only with its body, after the token: until then its grey skeleton strip sits where the
        // header belongs (measured on web with no UTD keys set: seats and bar from this layer, a grey strip and no header
        // above them). So this layer draws the room's own background and header over that strip too, in the same place
        // the kit will draw them once connected: the kit puts headerWidget first in its Column at the very top with no
        // SafeArea of its own (utd_audio_room.dart:737-741), and RoomHeader carries its own top padding (35.h,
        // room_header.dart:65). This layer therefore lays out the same Column and lets the header take its natural
        // height. It must not squeeze the header into a strip of height topOffset(): before the kit's header has laid
        // out, topOffset falls back to padding.top + 96 (room_screen.dart:131), which on web is 96 — shorter than the
        // header itself (35.h padding + the 50.h owner capsule + the rank/visitors row), so the strip clipped the
        // share/exit circles, the rank, the visitors and the capsule's UID line.
        return Stack(
          children: [
            const Positioned.fill(child: RoomBackground()),
            Material(
              type: MaterialType.transparency,
              child: Column(
                key: ValueKey(instant ? 'room_engine_instant' : 'room_engine_failed'),
                children: [
                  RoomHeader(
                    imageColorEntity: RoomData.instance.room.ownerImageColor,
                    specialIdImage: RoomData.instance.room.ownerSpecialId ?? '',
                  ),
                  Expanded(
                    child: SingleChildScrollView(
                      physics: const ClampingScrollPhysics(),
                      child: Column(
                        children: [
                          if (mode != null) _seats(context, mode!),
                          if (!instant) ...[
                            AppSpace.lg.hBox,
                            _Notice(onRetry: onRetry, retrying: retrying),
                          ],
                        ],
                      ),
                    ),
                  ),
                  bottomBar,
                ],
              ),
            ),
          ],
        );
      },
    );
  }

  /// The empty seats in the mode's own arrangement (its container when it has one, else its rows), each the room's own empty seat.
  Widget _seats(BuildContext context, UTDRoomMode m) {
    final size = m.computeSeatSize(MediaQuery.sizeOf(context).width);
    Widget seat(int i) => EmptySeat(index: i, size: size);
    final seats = [for (var i = 0; i < m.seatCount; i++) SeatState(index: i)];
    if (m.containerBuilder != null) {
      return m.containerBuilder!(
        seats,
        (i) => SizedBox(width: size, height: size, child: seat(i)),
      );
    }
    return Column(
      children: [
        for (final row in m.rows)
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              for (final i in row)
                Padding(
                  padding: const EdgeInsets.all(AppSpace.xs),
                  child: SizedBox(width: size, height: size, child: seat(i)),
                ),
            ],
          ),
      ],
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice({required this.onRetry, required this.retrying});

  final VoidCallback onRetry;
  final bool retrying;

  /// The notice sits on the room's own picture (a purple default or the owner's), not on a page of the look: its ink is the fixed light
  /// cover ink in both looks (the kit's empty panel reads the look's text colour, which is dark on the light look and vanished on the purple).
  @override
  Widget build(BuildContext context) {
    // Fixed ink, the same in both looks: white for the title, white at 80% for the line under it and the mic.
    const ink = ColorManager.white;
    final soft = ColorManager.white.withValues(alpha: 0.8);
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      child: Column(
        key: const ValueKey('room_engine_notice'),
        children: [
          Icon(
            Icons.mic_off_rounded,
            key: const ValueKey('room_engine_notice_icon'),
            size: AppSize.avatarMd.w,
            color: soft,
          ),
          AppSpace.md.hBox,
          Text(
            RoomStrings.engineUnavailableTitle.tr(),
            key: const ValueKey('room_engine_notice_title'),
            textAlign: TextAlign.center,
            style: AppText.title(context, color: ink),
          ),
          AppSpace.sm.hBox,
          Text(
            RoomStrings.engineUnavailableSub.tr(),
            key: const ValueKey('room_engine_notice_message'),
            textAlign: TextAlign.center,
            style: AppText.caption(context, color: soft),
          ),
          AppSpace.lg.hBox,
          AppButton(
            label: RoomStrings.engineRetry,
            onPressed: retrying ? null : onRetry,
            isLoading: retrying,
            expand: false,
          ),
        ],
      ),
    );
  }
}

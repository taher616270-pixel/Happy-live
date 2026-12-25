import 'dart:math' as math;

import 'package:flutter/widgets.dart';
import 'package:general/src/core/ui/app_tokens.dart' show AppRadius;
import 'package:general/src/features/room/engine/room_session.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_metrics.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_rows.dart';
import 'package:general/src/features/room/presentation/room_controller.dart' show RoomData;
import 'package:general/src/features/room/room_colors.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart' show SeatState, UTDSeatContainerBuilder;

/// [layout] while no scene mode runs in the room, and the scene mode's seats and view while one does (see [SceneModeSeats]).
UTDSeatContainerBuilder withSceneModes(UTDSeatContainerBuilder layout) =>
    (seats, seatAt) => SceneModeSeats(seats: seats, seatAt: seatAt, layout: layout);

/// The seats of a room. While a scene mode (`room.scene.mode`) runs in it: the owner's seat and the mode's own seats (1 to its `seats`)
/// in one row, the mode's view under them in the room the seats leave above the chat, and the other seats in a row of their own that
/// scrolls. Otherwise [layout] as it is. The seats are the same seats: nobody moves and the engine's layout does not change.
class SceneModeSeats extends StatelessWidget {
  const SceneModeSeats({super.key, required this.seats, required this.seatAt, required this.layout, this.roomId});

  final List<SeatState> seats;
  final Widget Function(int seatIndex) seatAt;
  final UTDSeatContainerBuilder layout;

  /// The room; the one the viewer is in when null.
  final String? roomId;

  @override
  Widget build(BuildContext context) {
    final modes = roomSceneModes.visible();
    if (modes.isEmpty) return layout(seats, seatAt);
    return ListenableBuilder(
      listenable: Listenable.merge([for (final m in modes) m.current]),
      builder: (context, _) {
        final room = roomId ?? RoomSession.instance.roomOrNull?.id?.toString();
        final running = room == null ? null : runningSceneMode(room);
        if (running == null) return layout(seats, seatAt);
        return _running(context, room!, running.mode, running.seats);
      },
    );
  }

  Widget _running(BuildContext context, String room, RoomSceneMode mode, int modeSeats) {
    final kitMode = RoomData.instance.utdController?.currentMode.value;
    final seatSize = kitMode?.computeSeatSize(MediaQuery.sizeOf(context).width) ?? 80.0;
    const gap = SeatMetrics.gridRowSpacing;
    final count = seats.length;
    final last = math.min(modeSeats, count - 1);
    final others = [for (var i = last + 1; i < count; i++) i];

    Widget fitted(Widget seat) => Flexible(child: FittedBox(fit: BoxFit.scaleDown, child: seat));

    final screen = MediaQuery.sizeOf(context);
    final room0 = screen.height - MediaQuery.paddingOf(context).top - SeatRows.topBarHeight - SeatRows.gridTopGap - SeatRows.chatReserve;
    final viewHeight = math.max(seatSize, room0 - seatSize - gap - (others.isEmpty ? 0 : seatSize + gap));

    return Column(
      key: const ValueKey('sceneModeSeats'),
      mainAxisSize: MainAxisSize.min,
      children: [
        SizedBox(
          height: seatSize,
          child: Row(mainAxisAlignment: MainAxisAlignment.spaceEvenly, children: [
            if (count > 0) fitted(seatAt(0)),
            for (var i = 1; i <= last; i++) fitted(_ModeSeat(index: i, child: seatAt(i))),
          ]),
        ),
        const SizedBox(height: gap),
        SizedBox(
          key: const ValueKey('sceneModeView'),
          width: double.infinity,
          height: viewHeight,
          child: mode.view(context, {'roomId': room, 'seats': modeSeats}),
        ),
        if (others.isNotEmpty) ...[
          const SizedBox(height: gap),
          SizedBox(
            key: const ValueKey('sceneModeOtherSeats'),
            height: seatSize,
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(children: [for (final i in others) seatAt(i)]),
            ),
          ),
        ],
      ],
    );
  }
}

/// A seat of the running scene mode: the seat with a ring, so the people in the mode are told apart from the others.
class _ModeSeat extends StatelessWidget {
  const _ModeSeat({required this.index, required this.child});

  final int index;
  final Widget child;

  @override
  Widget build(BuildContext context) => DecoratedBox(
        key: ValueKey('sceneModeSeat$index'),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(AppRadius.md),
          border: Border.all(color: RoomColors.textForgetColor, width: 1.5, strokeAlign: BorderSide.strokeAlignOutside),
        ),
        child: child,
      );
}

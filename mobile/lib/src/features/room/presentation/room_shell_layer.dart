/// The room's app-wide layer: the banner strip that floats over every route,
/// and the floating mini-window a minimized audio or live room leaves behind.
///
/// `core/app.dart` used to compose this itself, which is why the shell knew
/// [RoomData], the live session and both kits' minimize state machines. It mounts
/// this one widget now — what a minimized room looks like, and which of the two
/// controllers is driving it, is the room's business.
library;

import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/overlay_strip_host.dart';
import 'package:general/src/components/utd_stream/live_session.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart';

class RoomShellLayer extends StatelessWidget {
  final Widget? child;

  const RoomShellLayer({super.key, required this.child});

  @override
  Widget build(BuildContext context) {
    return Stack(
      fit: StackFit.expand,
      children: [
        Column(
          children: [
            Expanded(
              child: ListenableBuilder(
                listenable: Listenable.merge([
                  di<RoomStateManager>().stateNotifier,
                  UTDMiniOverlayMachine.instance.stateNotifier,
                ]),
                builder: (context, _) {
                  final isMinimized =
                      UTDMiniOverlayMachine.instance.isMinimizing;
                  final isAudioRoomVisible =
                      di<RoomStateManager>().isInAudioRoom && !isMinimized;
                  final stack = OverlayStripHost(child: child);
                  return isAudioRoomVisible
                      ? MediaQuery.removePadding(
                          context: context,
                          removeTop: true,
                          removeBottom: true,
                          child: stack,
                        )
                      : stack;
                },
              ),
            ),
          ],
        ),
        ValueListenableBuilder<UTDMiniOverlayState>(
          valueListenable: UTDMiniOverlayMachine.instance.stateNotifier,
          builder: (_, state, __) {
            if (state != UTDMiniOverlayState.minimizing) {
              return const SizedBox.shrink();
            }
            final controller = RoomData.instance.utdController;
            if (controller == null) return const SizedBox.shrink();
            return UTDMiniOverlayPage(controller: controller);
          },
        ),
        // Live (video) mini-window: the live feature owns its OWN minimize
        // state (separate from the audio kit above). When a live room is
        // minimized, the live session draws its floating PiP overlay — host
        // video, draggable, tap to restore. With no live feature there is none.
        ValueListenableBuilder<LiveMinimizeState>(
          valueListenable: LiveSessions.current.minimizeState,
          builder: (_, __, ___) =>
              LiveSessions.current.buildMiniWindow() ??
              const SizedBox.shrink(),
        ),
      ],
    );
  }
}

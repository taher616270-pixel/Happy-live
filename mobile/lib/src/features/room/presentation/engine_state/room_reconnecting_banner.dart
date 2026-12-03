import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/connection_bar.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart';

/// A small bar in the room while the kit is getting the connection back (`UTDConnectionState.reconnecting`). The kit (4.0) keeps trying for up to 20
/// minutes and the room said nothing the whole time: the user sat in a room whose sound was gone. It hides itself the moment the connection is back.
///
/// It sits under the header, so it never covers the exit button, and takes no touch (the room under it stays usable).
class RoomReconnectingBanner extends StatelessWidget {
  const RoomReconnectingBanner({super.key, required this.controller, required this.topOffset});

  /// The room's kit controller (null until the kit has made it).
  final ValueListenable<UTDRoomController?> controller;

  /// Where the header ends.
  final double Function() topOffset;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<UTDRoomController?>(
      valueListenable: controller,
      builder: (context, kit, _) {
        if (kit == null) return const SizedBox.shrink();
        return ValueListenableBuilder<UTDConnectionState>(
          valueListenable: kit.connectionState,
          builder: (context, state, _) {
            if (state != UTDConnectionState.reconnecting) return const SizedBox.shrink();
            return Positioned(
              top: topOffset() + AppSpace.xs,
              left: 0,
              right: 0,
              // Claims the app-wide "No internet connection" strip only while this bar is up (the kit says `reconnecting`): before that the kit
              // is still `connected` and the user must keep seeing the strip. Released when the state changes or the room closes.
              child: OwnsConnectionBar(child: IgnorePointer(
                child: Align(
                  alignment: Alignment.topCenter,
                  child: Container(
                    key: const ValueKey('room_reconnecting_banner'),
                    constraints: BoxConstraints(minHeight: 30.h),
                    padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.xs.h),
                    decoration: BoxDecoration(
                      color: AppRole.coverScrimStrong,
                      borderRadius: BorderRadius.circular(AppRadius.full),
                      border: Border.all(color: AppRole.coverScrimBorder),
                    ),
                    child: Center(
                      widthFactor: 1,
                      child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        // A square of its own, whatever the spinner is (an admin may set a loading picture, twice as big as the ring): it is fitted
                        // and clipped inside, so the bar never grows with it.
                        ClipRect(
                          child: SizedBox(
                            key: const ValueKey('room_reconnecting_spinner'),
                            width: 14,
                            height: 14,
                            child: FittedBox(child: AppLoading(color: AppRole.onCover, size: 14)),
                          ),
                        ),
                        AppSpace.sm.wBox,
                        Material(
                          type: MaterialType.transparency,
                          child: Text(
                            RoomStrings.reconnecting.tr(),
                            style: AppText.caption(context, color: AppRole.onCover),
                          ),
                        ),
                      ],
                    ),
                    ),
                  ),
                ),
              )),
            );
          },
        );
      },
    );
  }
}

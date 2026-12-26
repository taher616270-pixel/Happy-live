import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/core/utils/permission_request.dart';
import '../../../../../core/index.dart';

class MicrophoneButton extends StatelessWidget {
  const MicrophoneButton({super.key});

  @override
  Widget build(BuildContext context) {
    if (AgoraConfig.isConfigured) return _agoraButton(context);
    final media = RoomData.instance.utdController?.mediaController;
    // No controller yet (pre-connect / teardown): render a static muted icon
    // rather than subscribing to throwaway notifiers allocated per build.
    if (media == null) {
      return _icon(false);
    }

    // Gate the mic on the local publish permission. On a role demotion the
    // engine revokes publish and stops the track, so a tap-to-enable would
    // fail — disable the control and show it muted.
    return ValueListenableBuilder<bool>(
      valueListenable: media.canPublish,
      builder: (context, canPublish, __) {
        return ValueListenableBuilder<bool>(
          valueListenable: media.isMicEnabled,
          builder: (BuildContext context, bool micOn, Widget? child) {
            final isOn = canPublish && micOn;
            return InkWell(
              onTap: () async {
                if (!canPublish) return;
                debugPrint(
                    '[MicrophoneButton] tapped — current state: $isOn, target: ${!isOn}');
                final targetState = !isOn;
                if (targetState) {
                  final status =
                      await PermissionRequest.ask(Permission.microphone);
                  debugPrint(
                      '[MicrophoneButton] microphone permission status: $status');
                  if (!status.isGranted) {
                    debugPrint(
                        '[MicrophoneButton] microphone permission NOT granted, aborting');
                    return;
                  }
                }
                // Toggling the mic publishes/unpublishes a track through the
                // realtime engine, which can throw (TrackPublishException /
                // NegotiationError / TimeoutException) when the media server is
                // unreachable or slow. These are server-side conditions, not app
                // bugs — catch them so a failed publish never crashes the room.
                try {
                  await media.setMicrophoneEnabled(targetState);
                  saveMicState(targetState);
                } catch (e, s) {
                  Methods.recordNonFatal(e, s,
                      reason: 'MicrophoneButton.setMicrophoneEnabled');
                  if (context.mounted) {
                    AppToast.error(context, StringManager.someThingWentWrong.tr());
                  }
                }
              },
              child: _icon(isOn),
            );
          },
        );
      },
    );
  }

  /// The same button on the Agora layer: canPublish/isMicEnabled/setMicrophoneEnabled
  /// mirror the kit media controller's surface.
  Widget _agoraButton(BuildContext context) {
    final agora = AgoraRoomController.instance;
    return ValueListenableBuilder<bool>(
      valueListenable: agora.canPublish,
      builder: (context, canPublish, __) {
        return ValueListenableBuilder<bool>(
          valueListenable: agora.isMicEnabled,
          builder: (context, micOn, __) {
            final isOn = canPublish && micOn;
            return InkWell(
              onTap: () async {
                if (!canPublish) return;
                final targetState = !isOn;
                if (targetState) {
                  final status =
                      await PermissionRequest.ask(Permission.microphone);
                  if (!status.isGranted) return;
                }
                try {
                  await agora.setMicrophoneEnabled(targetState);
                  saveMicState(targetState);
                } catch (e, s) {
                  Methods.recordNonFatal(e, s,
                      reason: 'MicrophoneButton.agoraSetMicrophoneEnabled');
                  if (context.mounted) {
                    AppToast.error(context, StringManager.someThingWentWrong.tr());
                  }
                }
              },
              child: _icon(isOn),
            );
          },
        );
      },
    );
  }

  Widget _icon(bool isOn) {
    return RoomControlsLooked(
      builder: (context, pictureIcons) => pictureIcons
          ? Image.asset(
              isOn ? RoomAssets.micOnIcon : RoomAssets.micOffIcon,
              width: 36.w,
              height: 36.h,
              fit: BoxFit.cover,
            )
          : CircleAvatar(
              radius: 19.5.r,
              backgroundColor: ColorManager.white.withValues(alpha: 0.1),
              child: Icon(
                isOn ? Icons.mic : Icons.mic_off,
                color: ColorManager.white,
                size: 24.sp,
              ),
            ),
    );
  }
}

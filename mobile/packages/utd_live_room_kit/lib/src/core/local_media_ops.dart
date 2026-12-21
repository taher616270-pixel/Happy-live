import 'package:utd_media_client/utd_media_client.dart';

import 'room_manager.dart';

/// The few calls the media controller makes on the local participant and on the host's unpublished preview track. They sit behind
/// this class so a test can replace them (a test has no camera and no media server), exactly as the foreground-service calls sit
/// behind `fgStart` and friends on the room controller. The default does what the controller always did.
class UTDLocalMediaOps {
  UTDLocalMediaOps(this._room);

  final UTDRoomManager _room;

  /// Whether the local participant exists (the room object was built).
  bool get hasParticipant => _room.localParticipant != null;

  /// Whether the connection to the media server is up (or coming back). A NEW track cannot be published when it is not: the media
  /// client throws `UnexpectedConnectionState('cannot publish track when not connected')`.
  bool get online {
    final state = _room.connectionState.value;
    return state == UTDConnectionState.connected || state == UTDConnectionState.reconnecting;
  }

  /// Turns the published camera on or off. [stopOnMute] true (the media client's own default) closes the camera when it is switched
  /// off and opens it again from scratch when it is switched on; false only disables the track and keeps the capture open, so the
  /// switch back on is immediate.
  Future<void> setCamera(bool on, {required bool stopOnMute}) async {
    final lp = _room.localParticipant;
    if (lp == null) return;
    if (stopOnMute) {
      await lp.setCameraEnabled(on);
      return;
    }
    final base = _room.room?.roomOptions.defaultCameraCaptureOptions ?? const CameraCaptureOptions();
    await lp.setCameraEnabled(on, cameraCaptureOptions: base.copyWith(stopCameraCaptureOnMute: false));
  }

  /// Whether the camera / the microphone is really published and on (what the media client says, not what the buttons say).
  bool get cameraPublished => _room.localParticipant?.isCameraEnabled() ?? false;
  bool get micPublished => _room.localParticipant?.isMicrophoneEnabled() ?? false;

  Future<void> setMic(bool on) async {
    final lp = _room.localParticipant;
    if (lp == null) return;
    await lp.setMicrophoneEnabled(on);
  }

  /// Switches the unpublished preview track on or off WITHOUT closing the camera: nothing is published, the same capture session
  /// goes on, and the video effects stay attached.
  Future<void> setPreviewCamera(LocalVideoTrack? track, bool on) async {
    if (track == null) return;
    if (on) {
      await track.unmute(stopOnMute: false);
    } else {
      await track.mute(stopOnMute: false);
    }
  }

  /// Opens the camera for the host's preview: a LOCAL, unpublished track.
  Future<LocalVideoTrack> createPreviewTrack(CameraCaptureOptions options) => LocalVideoTrack.createCameraTrack(options);

  /// Publishes the preview track (a muted track is published muted).
  Future<void> publishPreview(LocalVideoTrack track) async {
    final lp = _room.localParticipant;
    if (lp == null) return;
    await lp.publishVideoTrack(track);
  }
}

import 'package:general/src/core/base/known_errors.dart';

/// What the audio room kit's and the stream engine's recoverable errors look like (timeouts, negotiation,
/// publishing, a participant disposed while leaving). Registered by every module that runs on that engine.
void registerStreamEngineErrors() {
  KnownErrors.registerNonFatal(
    const [
      'org.webrtc',
      'NegotiationError',
      'TrackPublishException',
      'RTCPeerConnection::addTransceiver',
      'Signal timeout',
      'waitFor',
      'MediaConnectException',
      'ConnectException',
      'Participant disposed',
      'Room disposed',
    ],
    stack: const ['package:utd_media_client/', 'package:utd_audio_room_kit/'],
    messageAllOf: const [
      ['addTransceiver', 'track is null'],
    ],
  );
  // the voice engine's VideoTrackRenderer fires unawaited Helper.setFocusPoint/setExposurePoint on every preview tap;
  // some devices NPE natively (DeviceOrientation.ordinal()). Focus is cosmetic, so nothing is reported.
  KnownErrors.registerQuiet(messageAllOf: const [
    ['PlatformException', 'DeviceOrientation.ordinal'],
    ['PlatformException', 'setFocusPoint'],
    ['PlatformException', 'setExposurePoint'],
  ]);
}

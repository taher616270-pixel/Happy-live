import 'package:general/src/core/base/known_errors.dart';

/// What the stream engine's recoverable errors look like (timeouts, negotiation, publishing, a participant disposed while leaving).
/// [KnownErrors] knows them from the start, so no feature registers them; the lists are here and not in KnownErrors so the engine's
/// names stay in one file. Only the engine itself (`utd_media_client`, its stack and its messages): a kit a feature builds on it is that
/// feature's plugin, and the feature's module registers the kit's signatures with [KnownErrors.registerNonFatal].
const List<String> streamEngineNonFatal = [
  'org.webrtc',
  'NegotiationError',
  'TrackPublishException',
  'RTCPeerConnection::addTransceiver',
  'Signal timeout',
  'waitFor',
  'MediaConnectException',
  'ConnectException',
  'Participant disposed',
];

const List<String> streamEngineNonFatalStack = ['package:utd_media_client/'];

const List<List<String>> streamEngineNonFatalAllOf = [
  ['addTransceiver', 'track is null'],
];

/// The engine's video renderer fires unawaited focus and exposure calls on every preview tap; some devices throw natively
/// (DeviceOrientation.ordinal()). Focus is cosmetic, so nothing is reported.
const List<List<String>> streamEngineQuietMessages = [
  ['PlatformException', 'DeviceOrientation.ordinal'],
  ['PlatformException', 'setFocusPoint'],
  ['PlatformException', 'setExposurePoint'],
];

/// Kept so the call a feature module already makes still compiles: the errors are known from the start and registering them again adds nothing.
@Deprecated('The base knows the stream engine errors from the start; delete the call.')
void registerStreamEngineErrors() {
  KnownErrors.registerNonFatal(streamEngineNonFatal, stack: streamEngineNonFatalStack, messageAllOf: streamEngineNonFatalAllOf);
  KnownErrors.registerQuiet(messageAllOf: streamEngineQuietMessages);
}

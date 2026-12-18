import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/known_errors.dart';

void main() {
  // Nothing registers them: the base knows the engine's errors from the start.
  test('a native WebRTC failure of the engine is recorded as non-fatal', () {
    // what a failed transceiver of the engine's Android WebRTC prints (its Java package ends in org.webrtc)
    expect(
      KnownErrors.isNonFatal('PlatformException(error, x.org.webrtc.PeerConnection.nativeAddTransceiver failed, null, null)'),
      isTrue,
    );
  });

  test('an error thrown inside the engine package is recorded as non-fatal by its stack', () {
    final stack = StackTrace.fromString('#0      Room.connect (package:utd_media_client/src/core/room.dart:120:7)\n');
    expect(KnownErrors.isNonFatal('Exception: connect timed out', stack: stack), isTrue);
  });

  test('the signatures the engine already had still count', () {
    expect(KnownErrors.isNonFatal('NegotiationError: offer failed'), isTrue);
    expect(KnownErrors.isNonFatal('addTransceiver: track is null'), isTrue);
  });

  test('an error of our own code stays a crash', () {
    final stack = StackTrace.fromString('#0      RoomScreen.build (package:general/src/features/room/presentation/room_screen.dart:10:3)\n');
    expect(KnownErrors.isNonFatal('Bad state: No element', stack: stack), isFalse);
  });

  test('the focus calls of the engine on some devices are quiet, with no registration', () {
    expect(KnownErrors.isQuietMessage('PlatformException(error, x, DeviceOrientation.ordinal(), null)'), isTrue);
    expect(KnownErrors.isQuietMessage('PlatformException(error, setFocusPoint failed)'), isTrue);
    expect(KnownErrors.isQuietMessage('PlatformException(error, something else)'), isFalse);
  });

  test('a kit built on the engine is its feature\'s plugin: unknown to the base until that feature registers it', () {
    final stack = StackTrace.fromString('#0      Kit.join (package:utd_example_kit/src/kit.dart:40:3)\n');
    expect(KnownErrors.isNonFatal('Exception: kit closed', stack: stack), isFalse);
    KnownErrors.registerNonFatal(const ['kit closed'], stack: const ['package:utd_example_kit/']);
    expect(KnownErrors.isNonFatal('Exception: something else', stack: stack), isTrue);
    expect(KnownErrors.isNonFatal('Exception: kit closed'), isTrue);
  });
}

/// WHICH kit release is on the other end of a request.
///
/// The kits once sent nothing that identified themselves — `Accept`, `Content-Type`, `X-App-Id` and
/// no more — so the server could not tell a device on 3.8.0 from one on a build from June. With the
/// version on the wire the server can tell what is out there and decide changes (a retirement of
/// an old behavior, for one) from what it sees, not from a guess.
///
/// Sent as `X-UTD-Kit: <package>/<version>`. It is a label, never a credential: it identifies the
/// library, not the app, the user, or the project — those already have their own headers.
///
/// [kitVersion] MUST equal `version:` in pubspec.yaml. A hand-kept constant drifts silently, so
/// `test/kit_version_test.dart` reads the pubspec and fails the build when the two disagree —
/// which makes forgetting to bump it a red test rather than a lie shipped to devices.
const String kitName = 'utd_audio_room_kit';

const String kitVersion = '4.5.1';

/// The value of the `X-UTD-Kit` header.
const String kitUserAgent = '$kitName/$kitVersion';

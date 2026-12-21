import 'dart:developer' as developer;

import 'package:flutter/foundation.dart';

/// Debug-only logging for the kit's hot paths.
///
/// `debugPrint` is **not** stripped from release builds: it formats its argument
/// and writes to the platform log every time it is called. On paths that run per
/// participant, per seat or per event that is real work in production — and it
/// leaks the kit's internals into the customer's logs.
///
/// Taking the message as a closure means the string is never even built unless
/// [kDebugMode] is true, so an interpolation like `'seat ${seat.index} → $x'`
/// costs nothing in release. The whole call is compiled away.
///
/// Use for diagnostics. Anything a customer must see in production belongs in a
/// real error path, not here.
void utdLog(String Function() message) {
  if (kDebugMode) debugPrint(message());
}

/// An INTEGRATION mistake the app developer must see — in release builds too.
///
/// [utdLog] is compiled out of release, which is right for diagnostics and wrong
/// for the class of error where the kit is being *called* incorrectly: a
/// host-only action fired from a viewer's device, a required field never sent.
/// Those fail silently on the handset, hide themselves from the developer, and
/// resurface weeks later as "your SDK is broken".
///
/// This is not hypothetical. Production logged **3,488 rejected PK calls** —
/// 3,261 of them from a single project, still arriving daily — because the
/// rejection was swallowed by a debug-only log nobody was reading.
///
/// Rare by construction: it fires on a wrong CALL, never on a wrong network. A
/// flaky request is diagnostics; calling a host action as a viewer is a bug.
void utdIntegrationError(String message, {String name = 'UTDStream'}) {
  // `debugPrint` FIRST, and it is the one that actually does the job.
  //
  // This used to be `developer.log(...)` alone, with a comment claiming it
  // survived release. It does not reach anyone: `dart:developer`'s log goes to
  // the Dart VM service, so in a release build with no debugger attached there
  // is nothing listening. An integrator searched 276,000 lines of logcat from a
  // live release device and found not one line from this function, while
  // `print`-based lines from the same session were all there (2026-09-23).
  //
  // `debugPrint` is `print` underneath, so it reaches stdout and therefore
  // logcat/console in release — the property the file's own doc comment relies
  // on, and the reason the diagnostic [utdLog] deliberately wraps it in
  // `kDebugMode` instead of the other way round.
  debugPrint('[$name] SEVERE: $message');
  // Kept as well so an attached DevTools session still gets the structured,
  // filterable record with its severity.
  developer.log(message, name: name, level: 1000);
}

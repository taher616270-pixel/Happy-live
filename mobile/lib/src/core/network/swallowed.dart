import 'package:firebase_crashlytics/firebase_crashlytics.dart';
import 'package:flutter/foundation.dart';

/// The one place a best-effort `catch` reports to: a failure the caller chose to live with is still written down
/// (debug console, and a Crashlytics breadcrumb that rides along with any real crash), never lost without a trace.
///
/// [where] names the spot (`ClassName.method`). The same spot is logged the first time and then every 50th, so a
/// failure in a loop cannot flood the console or the breadcrumb buffer.
void logSwallowed(Object error, StackTrace? stack, String where) {
  final count = _counts.update(where, (n) => n + 1, ifAbsent: () => 1);
  if (count != 1 && count % _every != 0) return;
  final line = 'swallowed at $where (#$count): ${error.runtimeType}';
  if (kDebugMode) debugPrint('⚠️ $line: $error');
  if (kIsWeb) return; // no Crashlytics on web
  try {
    FirebaseCrashlytics.instance.log(line);
  } catch (_) {
    // Crashlytics not initialised (a test, an early boot step): the debug line above is all there is.
  }
}

const int _every = 50;
final Map<String, int> _counts = {};

@visibleForTesting
int swallowedCountFor(String where) => _counts[where] ?? 0;

@visibleForTesting
void resetSwallowedForTest() => _counts.clear();

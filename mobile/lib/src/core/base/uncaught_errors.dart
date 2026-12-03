import 'package:dio/dio.dart' show DioException;
import 'package:firebase_crashlytics/firebase_crashlytics.dart';
import 'package:general/src/core/base/known_errors.dart';
import 'package:general/src/core/network/crash_report_rule.dart';
import 'package:general/src/core/utils/methods.dart';

/// The app's last two error handlers (`PlatformDispatcher.onError` and the zone guard of `main`). A failed request that nobody
/// caught follows the rule of the HTTP layer ([NetworkCrashRule.needsIssue]): the phone's network, an answer the app handles or a
/// deploy is a log line, and one the interceptor already recorded is not recorded twice.
abstract final class UncaughtErrors {
  /// `PlatformDispatcher.onError`: true = handled.
  static bool platform(Object error, StackTrace stack, {required bool firebaseReady}) {
    if (KnownErrors.isQuietStack(stack)) {
      Methods.printLog('⚠️ Snoozing package error: $error');
      return true;
    }
    if (KnownErrors.isQuietMessage(error.toString())) {
      Methods.printLog('⚠️ Snoozing known plugin error: $error');
      return true;
    }
    if (!firebaseReady) {
      Methods.printLog('⚠️ Uncaught error (Crashlytics off): $error');
      return true;
    }
    if (_onlyALogLine(error)) return true;
    // Errors a module registered as survived are recorded non-fatal so they don't read as app crashes.
    final survived = KnownErrors.isNonFatal(error.toString(), stack: stack);
    FirebaseCrashlytics.instance.recordError(error, stack, fatal: !survived);
    return true;
  }

  /// The zone guard of `main`.
  static void zone(Object error, StackTrace stack, {required bool firebaseReady}) {
    Methods.printLog("❌ Uncaught Zone Error: $error");
    final errorText = error.toString();
    if (KnownErrors.isQuietMessage(errorText)) {
      // A known harmless plugin error a module registered: nothing to recover,
      // so don't pollute Crashlytics.
      return;
    }
    if (!firebaseReady) return;
    if (_onlyALogLine(error)) return;
    // Errors that reach the zone guard were survived (the app did not crash).
    // The ones a module registered as non-fatal (device-level
    // errors, plugin reply bounces) are not app crashes either.
    final isKnownNonFatal = KnownErrors.isNonFatal(errorText, stack: stack);
    // Network (Dio) errors are not app crashes: reaching the zone means the app survived.
    final isNetworkError = errorText.contains('DioException') || errorText.contains('package:dio/');
    FirebaseCrashlytics.instance.recordError(error, stack, fatal: !(isKnownNonFatal || isNetworkError));
  }

  /// A failed request that is no issue (or is one already): its log line, and nothing more.
  static bool _onlyALogLine(Object error) {
    if (error is! DioException || NetworkCrashRule.needsIssue(error)) return false;
    Methods.logBreadcrumb(NetworkCrashRule.breadcrumbOf(error));
    return true;
  }
}

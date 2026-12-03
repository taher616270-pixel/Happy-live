import 'package:general/src/core/index.dart';

/// Network failure copy. The strings themselves live in [StringManager] so the
/// translation files have a constant to hang off — this class is only the
/// network-layer name for them.
class FailureMessage {
  const FailureMessage._();

  static const String noInternetConnection = StringManager.noInternetConnection;
  static const String requestCancelled = StringManager.errRequestCancelled;
  static const String serviceUnavailable = StringManager.errServiceUnavailable;
  static const String methodAllowed = StringManager.errMethodAllowed;
  static const String unexpectedErrorOccurred =
      StringManager.errUnexpectedErrorOccurred;
  static const String connectionRequestTimeout =
      StringManager.errConnectionRequestTimeout;
  static const String sendTimeoutInConnectionWithAPIServer =
      StringManager.errSendTimeout;
  static const String unableToProcessTheData =
      StringManager.errUnableToProcessTheData;
}

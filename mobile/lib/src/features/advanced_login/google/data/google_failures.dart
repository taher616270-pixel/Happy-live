import 'package:general/src/core/index.dart';
import 'package:general/src/features/advanced_login/advanced_login_strings.dart';

/// A failure of the Google account picker said in words the person reads (translated). The base shows a [DefaultError] as its
/// text; it knows nothing of Google.
DefaultError googleFailure(String key) => DefaultError(key.tr());

/// What a Google SDK error means to the person: the plugin's own codes become the four messages; anything else goes on as it is
/// (the base's own conversion of network and server errors still applies to it).
Object googleFailureOf(Object error) {
  if (error is PlatformException) {
    switch (error.code) {
      case 'network_error':
        return googleFailure(AdvancedLoginStrings.networkError);
      case 'sign_in_canceled':
      case 'canceled':
        return googleFailure(AdvancedLoginStrings.canceled);
      case 'sign_in_failed':
      case 'failed':
        return googleFailure(AdvancedLoginStrings.failed);
      default:
        return DefaultError(error.message ?? AdvancedLoginStrings.unknown.tr());
    }
  }
  return error;
}

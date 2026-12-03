/// Strings owned by the advanced_login feature (moved out of the base constants). A key is the English text itself, so the
/// translations already in assets/translations keep answering for it.
abstract final class AdvancedLoginStrings {
  static const String signInWithGoogle = "Sign in with Google";
  static const String googleAccount = "Google Account";
  static const String linkedTo = "Your account is linked to:";
  static const String linkAnother = "Link another sign-in";
  static const String email = "Email";
  static const String phoneNumber = "Phone number";

  static const String failed = "Google sign-in failed, please try again.";
  static const String networkError =
      "Google sign-in failed: Network error, check your internet connection.";
  static const String canceled = "Google sign-in canceled by user.";
  static const String unknown = "Unknown Google sign-in error.";
}

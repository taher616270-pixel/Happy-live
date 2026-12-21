
class StringManager {
  static const String pleaseChooseDeletionReason = "Please choose a reason";
  const StringManager._();

  static const String android = 'Android';
  static const String ios = 'IOS';
  static const String web = 'Web';

  static const String connectionProblemHint =
      "Couldn't connect. Check your internet connection and try again.";

  static const String fontFamily = 'AppFont';

  static const String sessionExpired =
      "Your session has expired. Please login again with this account";

  static const String notificationSettings = 'Notification settings';
  static const String notifications = 'Notifications';
  static const String editName = 'Edit name';
  static const String sizeUnitB = 'bytes';
  static const String sizeUnitKb = 'KB';
  static const String sizeUnitMb = 'MB';
  static const String sizeUnitGb = 'GB';
  static const String nothingToSetHereYet = 'Nothing to set here yet';
  static const String notificationsChannelsNote =
      'Choose how each kind of notification reaches you.';
  static const String notificationsEmailNotEnabled =
      'Email is not enabled in this app';
  static const String notificationsColumnApp = 'App';
  static const String notificationsColumnMail = 'Mail';
  static const String notificationsAddEmail =
      'Add your email in account settings';

  static const String submit = "Submit";

  static const String days = "Days";
  static const String share = "Share";
  static const String username = "Enter your username";
  static const String requiredField = "The field is required.";

  static const String login = "Login";
  static const String logOut = "Log out";
  static const String loggedOut = "You have been signed out";
  static const String logOutDescribe = "Are you sure you want to sign out?";
  static const String clearCache = "Clear cache";
  static const String clearCacheDesc = "Clear temporary files and cached images";

  static const String deleteDescribe =
      "Are you sure you want to delete your account?";
  static const String recoverPassword_ = "Forgot password";
  static const String next = "Next";
  static const String languageDownloadFailed =
      "Couldn't download this language. Check your connection and try again.";
  static const String getStarted = "Get Started";

  static const String home = "Home";
  static const String mine = "Mine";
  static const String send = "Send";
  static const String select = "Select";


  static const String confirmation = "Confirmation";
  static const String add = "Add";
  static const String whatsapp = "WhatsApp Number";
  static const String readAndAcceptToDeleteAccount =
      "I understand the consequences of deleting my account";
  static const String pleaseAcceptYoDeletion = "Please confirm that you understand before deleting your account";
  static const String chooseDeletionReason =
      "Why are you deleting your account?";

  // Permanent ban: hides the target from the home + blocks re-entry.
  // Single-active-session kick (505): NOT a ban — the dialog title must say so.
  // Shown ONLY for the server's explicit 505; an ordinary expired/revoked token
  // (401) gets [sessionEndedTitle] and a ban gets [accountRestrictedTitle].
  static const String loggedInFromAnotherDevice = "Signed in from another device";
  static const String loggedInFromAnotherDeviceDesc =
      "Your account was signed in on another device, so this session was signed out.";
  static const String sessionEndedTitle = "Session ended";
  static const String accountRestrictedTitle = "Your account is restricted";
  // Account-ban screen (BannedScreen), opened for any `user_banned` response.
  static const String accountBannedTitle = "Your account is banned";
  static const String accountBannedBody =
      "You can't use the app while your account is banned.";
  static const String banPermanentNotice = "This ban is permanent";
  static const String banEndsOnNotice = "Your ban ends on {date}";
  static const String banContactSupport = "Contact customer support";
  static const String banTemporaryTitle = "Your account is temporarily suspended";
  static const String banTemporaryBody =
      "Your account will be back automatically when the ban ends.";
  static const String banCountdownHours = "Hours";
  static const String banCountdownMinutes = "Minutes";
  static const String banContactPhone = "Call customer support";
  static const String banContactWhatsapp = "Contact via WhatsApp";
  static const String banContactEmail = "Contact via email";
  // Shown instead of a silent logout when the device's secure
  // storage had to be wiped and rebuilt (e.g. Android invalidated the
  // Keystore key after a screen-lock change) — the user needs to know WHY,
  // not just land back on the login screen with no explanation.
  static const String securityStorageResetTitle = "Sign in again for security";
  static const String securityStorageResetDesc =
      "For your security, you need to sign in again on this device.";
  static const String banReason = "Reason";
  static const String somethingWrong = "Something Wrong";

  ////////////////////////

  static const String deleteAccount = "Delete account";
  static const String password = "Password";
  static const String signInWithEmail = "Sign in with Email";
  static const String createNewAccount = "Create a new account";
  static const String passwordMin8 = "Password must be at least 8 characters";
  static const String emailCodeSentTo = "We sent a code to {email}";
  static const String verifyYourEmail = "Verify your email";
  static const String enterSixDigitCode = "Enter the 6-digit code";
  static const String resetYourPassword = "Reset your password";
  static const String forgotEmailSubtitle = "Enter your email and we will send you a code to reset your password";
  static const String sendCodeButton = "Send code";
  static const String chooseNewPassword = "Choose a new password";
  static const String passwordChangedSignIn = "Your password was changed. Sign in with the new one.";
  static const String emailNotAvailableNow = "Email is not available right now";
  static const String wrongEmailOrPassword = "Wrong email or password";
  static const String errTooManyRequests = "Too many requests. Try again shortly.";
  static const String tooManyEmailAttempts = "Too many attempts. Try again in a few minutes.";
  static const String signUp = "Sign up";

  static const String confirm = "Confirm";
  static const String save = "Save";

  static const String resendCode = "Resend";

  static const String all = "All";

  // Handling data

  // Explore

  static const String today = "Today";

  static const String views = "Views";

  //explore
  static const String noDataYet = 'No data found yet';
  static const String noMatchingData = 'No data matches your search';
  static const String notificationInbox = 'Notifications';
  static const String noAlerts = "No notifications yet";
  static const String notificationDetails = "Notification";
  static const String notificationOpenLink = "Open link";
  static const String notificationGone = "This notification is no longer available";
  static const String notificationMarkAllRead = "Mark all as read";
  static const String allNotifications = "All notifications";
  static const String timeJustNow = "Just now";
  static const String timeMinutesAgo = "{1} a minute ago|{count} minutes ago";
  static const String timeHoursAgo = "{1} an hour ago|{count} hours ago";
  static const String timeDaysAgo = "{1} a day ago|{count} days ago";
  static const String emptyNotifications =
      "You're all caught up, no new notifications for now";
  static const String success = "Success";

  static const String no = "No";
  static const String yes = "Yes";
  static const String pleaseWait_ = 'Please wait...';
  static const String close = 'Close';

  static const String search = "Search";
  static const String searchByNameOrId = "Search by name or ID";

  static const String photo = "Photo";

  static const String yourDescriptionLessThan =
      "Your Description Less Than 10 Char";

  static const String cancel = "Cancel";
  static const String restore = "Restore";
  static const String accountDeletedTitle = "Account deleted";
  static const String accountDeletedUntil = "Your account is deleted. You can restore it until {date}. Restore it?";
  static const String accountDeletedNoDate = "Your account is deleted. You can restore it. Restore it?";
  static const String takePhoto = "Take photos";
  static const String selectFromAlbum = "Select from album";
  static const String ok = "OK";
  static const String theTextHasBeenCopied = "The text has been copied";
  static const String report = "Report";
  static const String offline = "Offline";
  static const String online = "Online";

  static const String email = "Email";

  ///profile
  static const String settings = 'Settings';

  static const String accountSettings = 'Account Settings';
  static const String accountSettingsSubtitle = 'Appearance, language, notifications';
  static const String privacyPolicy = 'Privacy statement';
  static const String language = 'Language settings';

  static const String aboutUs = 'About us';
  static const String termsOfService = 'Terms of Service';
  static const String bound = 'Linked';

  static const String warning = "Warning";

  ///common
  ///errors and toasts
  static const String tryAgain = "Try again";
  static const String more = "More";
  /// Generic failure text shown when an operation cannot complete.
  static const String someThingWentWrong = "Something went wrong";

  static const String other = 'Other';
  static const String description = "Description";
  static const String screenshot = 'Screenshot';
  static const String followDevice = "Follow the device";
  static const String notAvailable = 'This feature is not available yet.';

  static const String appearance = "Appearance";
  static const String preferences = 'Preferences';
  static const String lightMode = "Light";
  static const String darkMode = "Dark";

  // Recover Password

  static const String delete = "Delete";

  static const String loading = "Loading...";
  static const String someThingWrong = "Something went wrong, please try again";
  static const String someWrong = "Something went wrong";
  static const String couldNotLoad = "Could not load, please try again";
  static const String unableToConnect =
      "Unable to connect to the server. Please check your internet connection.";
  static const String refresh = "Refresh";
  static const String signUpPrompt = "Don't have an account? Sign up";
  static const String createAccount = "Create account";
  static const String loginPrompt = "Already have an account? Log in";
  static const String pleaseTryAgain = "Please try again later ...";

  static const String showLess = "Show less";

  static const String updateNow = "Update Now";

  static const String updateOptionalTitle = "New features and improvements";
  static const String updateOptionalSubtitle =
      "We've added new features and fixed bugs to improve your experience.";
  static const String updateForcedTitle =
      "Please update to continue using the app";
  static const String updateForcedSubtitle =
      "A critical update is available. To continue enjoying our app, please update to the latest version.";
  static const maybeLater = "Maybe Later";

  static const String updatDesc = "Update App to enjoy new features";
  static const String updateFromStore = "Please update the app from your app store.";

  static const String status = "Status";
  // Brand name used in compile-time interpolated strings (and as the
  // translation KEY for those strings in locale_keys.g.dart — both reference this
  // same const, so changing it keeps key and lookup in sync). It MUST stay a
  // const (it feeds `const` strings + `.tr()` keys), so it can't be a runtime
  // config value; the LIVE user-facing brand is ConstantsManager.appDisplayName
  // (read from the native app label at startup) / ConstantsManager.appURL (from
  // config_app). The neutral default here is overridable per build:
  //   flutter build ... --dart-define=APP_BRAND_NAME=<Brand>
  static const String appName =
      String.fromEnvironment('APP_BRAND_NAME', defaultValue: 'App');

  static const String areYouSureExit = "Are you sure you want to close app?";
  static const String note = "Exit";

  static const String hiTemp = "Hi, welcome to $appName";
  static const String feedbackDescription =
      "Your feedback helps us improve. While we may not be able to respond to every message, we truly appreciate your input. Thank you for your understanding!";
  static const deleteAccountWarning = "You are deleting your account";
  static const deleteAccountConfirmation =
      "Please confirm the following and proceed with caution";
  static const deleteAccountDetails =
      "Deleting your account means you will temporarily give up access to your current account and its data. However, if you register again using the same registration method, your previous data may be restored and linked to your new account automatically. Until then, you will not be able to log in or access any associated information.";

  static const String user = 'User';
  static const String invalidEmail = 'Please enter a valid email address';
  static const String noConnection = 'No connection';

  static const String subtitleGif =
      'GIF files are currently not allowed. Please select an image in JPG or PNG format.';
  static const String warningGif =
      'Animated images (GIF or WebP) are not allowed.';
  static const String picSize =
      "The image size is too large. Please select an image smaller than 2 MB";

  static const String bySigningUp = "By signing up, you agree to our";
  static const String privacyPolicy_ = "Privacy Policy";

  static const String noInternetConnection = "No internet connection";
  static const String cacheClearedSuccessfully = "Cache cleared successfully";
  static const String errorClearingCache = "Error clearing cache";
  static const String notFoundPage = "Not Found";
  static const String noImageSelected = "No image selected";
  static const String loadingSomeResources = "Loading some resources...";

  static const String idWithValue = "ID: {id}";
  static const String versionWithValue = "Version {version}";
  static const String allRightsReserved =
      "© {year} $appName. All rights reserved.";
  static const String aboutTheApp = "About the App";
  static const String contentWillBeAddedSoon = "Content will be added soon";

  // ─── Network failure messages ──────────────────────────────────────────
  // Surfaced to the user by NetworkExceptions, so they belong here with every
  // other translatable string. FailureMessage aliases these.
  static const String errRequestCancelled = "Request Cancelled";
  static const String errServiceUnavailable = "Service unavailable";
  static const String errMethodAllowed = "Method Not Allowed";
  static const String errUnexpectedErrorOccurred = "Unexpected error occurred";
  static const String errConnectionRequestTimeout = "Connection request timeout";
  static const String errSendTimeout =
      "Send timeout in connection with API server";
  static const String errUnableToProcessTheData = "Unable to process the data";
  static const String errUnknown = "Unknown error";
  static const String errInvalidStatusCode =
      "Received invalid status code: {code}";
  static const String notificationChannelDescription =
      'Used for important notifications.';
  static const String notificationUploading = 'Uploading';
  static const String notificationUploadingProgress = 'Uploading: {progress}%';
  static const String notificationUploadChannelDescription =
      'Shows upload progress';

  static const String homeEmptyTitle = "Nothing here yet";
  static const String homeEmptySubtitle =
      "There is nothing to show here right now. You can still search for people.";
  static const String yesterday = 'Yesterday';
  static const String kitLibrary = "UI kit";
  static const String kitButtons = "Buttons";
  static const String kitFields = "Text fields";
  static const String kitRows = "Rows and cards";
  static const String kitChoices = "Choices and tabs";
  static const String kitFeedback = "Messages and dialogs";
  static const String kitSampleTitle = "Sample title";
  static const String kitSampleBody = "A short description under the title";
  static const String kitSampleName = "Sample name";
  static const String kitSampleError = "This is an error message";
  static const String kitShowToast = "Show a message";
  static const String kitShowDialog = "Show a dialog";
  static const String kitStates = "Loading, empty and error";
  static const String kitShowSheet = "Show a sheet";
  static const String kitShowConfirm = "Show a confirm question";
}

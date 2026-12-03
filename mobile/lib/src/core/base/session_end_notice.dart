/// Why a session ended, carried alongside the message instead of guessed by the
/// screen that reports it.
///
/// The intro page shows the title and text of the reason it is handed. "Someone
/// else opened your account" is the single most alarming thing this app can
/// say; it must be said only when the server actually said it.
enum SessionEndReason {
  /// The presented token is no longer valid (HTTP 401): expired, revoked, or
  /// invalidated by a password change. This is NOT evidence of a second device
  /// and is the default whenever nothing more specific is known.
  expired,

  /// The server said so explicitly: `CheckLatestToken` answers HTTP 505 when
  /// the token used is not the newest one issued to the account.
  anotherDevice,

  /// A moderator ended the session. [SessionEndNotice.detail] carries the
  /// reason and duration the server sent, and it is what the user is shown.
  banned,

  /// The device's secure storage (OS Keystore/Keychain) became unreadable —
  /// e.g. Android invalidates the encryption key when the screen lock changes
  /// (`KeyPermanentlyInvalidatedException`). The corrupted keystore was
  /// wiped and rebuilt empty; there is no token left to recover, so the user
  /// must sign in again. NOT the same message as [expired]: this is a device
  /// security event, not a stale/revoked token, and saying so avoids the user
  /// thinking the app itself failed.
  securityStorageReset,
}

class SessionEndNotice {
  const SessionEndNotice(this.reason, {this.detail, this.title, this.body});

  final SessionEndReason reason;

  /// Server-supplied text. Displayed only for [SessionEndReason.banned], where
  /// the server localizes it; the other two reasons have translated copy of
  /// their own and must not fall back to an untranslated server string.
  final String? detail;

  /// The wording the server sent for [SessionEndReason.anotherDevice]
  /// (`data.notice`, in the user's language, naming the new device). Either
  /// part missing keeps the app's own translated text.
  final String? title;
  final String? body;

  /// Route arguments arrive as `Object?`. A bare String from a caller that
  /// predates this type is read as an ordinary expiry, never as a second-device
  /// sign-in — the alarming reading is opt-in, not the default.
  static SessionEndNotice? from(Object? arguments) {
    if (arguments is SessionEndNotice) return arguments;
    if (arguments is String && arguments.trim().isNotEmpty) {
      return SessionEndNotice(SessionEndReason.expired, detail: arguments);
    }
    return null;
  }
}

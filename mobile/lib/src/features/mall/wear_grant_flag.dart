import 'package:shared_preferences/shared_preferences.dart';

import 'wear_refresh_gate.dart';

/// Bridge for a grant push that lands while the app is backgrounded (app#160).
/// The background isolate cannot reach the main isolate's [WearRefreshGate] (and
/// the current user is in memory only), so it leaves one flag in
/// SharedPreferences; the main isolate turns it into
/// [WearRefreshGate.requestFromPush] when the app resumes.
///
/// The flag is not keyed by user (the id is unavailable in that isolate), so a
/// new session clears it instead: a hint for the previous account is never
/// replayed on the next one.
class WearGrantFlag {
  WearGrantFlag._();

  static const String key = 'wear_grant_hint';

  /// Background isolate.
  static Future<void> write() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(key, true);
  }

  /// Main isolate, on resume. Reads, clears, and forwards at most one request.
  static Future<bool> consume(
      {void Function() onGrant = WearRefreshGate.requestFromPush}) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.reload(); // the flag was written by another isolate
    if (prefs.getBool(key) != true) return false;
    await prefs.remove(key);
    onGrant();
    return true;
  }

  /// New session (login / switch account).
  static Future<void> clear() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(key);
  }
}

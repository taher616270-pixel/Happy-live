import 'dart:async';

import 'package:general/src/core/index.dart';

/// The one place that acts on a ban, whether it arrives as an HTTP refusal
/// (the Dio interceptor) or as the realtime `UserBanChanged` event on the
/// user's personal channel.
///
/// What each arrival does:
///  * whole-app ban (`account_banned`, 403): the banned screen opens
///    over everything, and any active session the user is in is left;
///  * one blocked action (`restriction_applied`, 377): a partial ban, which the
///    base does not act on; whoever installs a [PartialBanHandler] gets it, and
///    with none the app simply keeps working;
///  * `ban_lifted`: a partial ban is lifted (handed to the handler); an account
///    ban sends the user to sign-in, because the server revoked every token
///    when it was applied.
///
/// Every side effect is a static slot so a test can replace it.
class BanService {
  BanService._();

  /// Who acts on partial bans (null: nobody, they are ignored).
  static PartialBanHandler? partialBan;

  /// Name of the ban event on the user's private channel.
  static const String eventName = 'UserBanChanged';

  /// Highest `seq` of a `UserBanChanged` event handled this session. Delivery is
  /// not ordered across a reconnect, so an event whose `seq` is not above this is
  /// stale (a late `ban_lifted` after an `account_banned`, or the reverse) and
  /// is dropped. A payload with no `seq` (0) is always handled.
  static int _lastSeq = 0;
  static int get lastSeq => _lastSeq;

  /// The last whole-app ban shown, kept so a bare force-disconnect (which
  /// carries no details) reopens the screen with the same reason and end date.
  static BanNotice? _lastBanned;

  /// True after the server closed the realtime connection for a ban or
  /// refused its channel authorization (403 `user_banned`): the realtime
  /// client must not reconnect or retry until the session changes.
  static bool realtimeStopped = false;

  // Side effects ------------------------------------------------------------

  static void Function(BanNotice notice) presentBanned = _defaultPresentBanned;
  static Future<void> Function() leaveActiveSession = _defaultLeaveActiveSession;
  static Future<void> Function() signOut = DioFactory.signOutLocally;

  // Entry points ------------------------------------------------------------

  /// An HTTP refusal. Whole-app bans open the screen; a partial ban goes to the
  /// [partialBan] handler.
  static void onRefusal(BanNotice notice) {
    if (notice.isRestriction) {
      partialBan?.refused(notice);
    } else {
      _showBanned(notice);
    }
  }

  /// The realtime connection dropped on its own. When a whole-app ban is
  /// already known (the event, or an HTTP refusal) the server closed it for
  /// that ban: the banned screen opens again with the same reason and the
  /// caller must not reconnect. Returns true in that case.
  static bool onConnectionLost() {
    final notice = _lastBanned;
    if (notice == null) return false;
    realtimeStopped = true;
    _showBanned(notice);
    return true;
  }

  /// A refused channel authorization. When it is the `user_banned` refusal
  /// (403) the connection is stopped for good; the HTTP interceptor has
  /// already opened the banned screen for the same response.
  static bool isAuthBanRefusal(Object error) {
    if (error is! DioException) return false;
    final data = error.response?.data;
    // Only the explicit `user_banned` body counts. A bare 501 is not a ban any
    // more (a proxy can send one), so it must not stop the realtime client.
    if (data is! Map || data['code'] != BanNotice.code) return false;
    final notice = BanNotice.fromResponse(error.response?.statusCode, data);
    if (notice == null || notice.isRestriction) return false;
    realtimeStopped = true;
    return true;
  }

  static void _showBanned(BanNotice notice) {
    _lastBanned = notice;
    presentBanned(notice);
  }

  /// The decoded payload of a `UserBanChanged` event. Unknown shapes are
  /// ignored: a bad event must never take the app down.
  static Future<void> onEvent(dynamic payload) async {
    if (payload is! Map) return;
    final seq = (payload['seq'] as num?)?.toInt() ?? 0;
    if (seq != 0) {
      if (seq <= _lastSeq) return;
      _lastSeq = seq;
    }
    try {
      switch (payload['type']) {
        case 'account_banned':
          final notice = _noticeOf(payload);
          if (notice == null) return;
          _showBanned(notice);
          await leaveActiveSession();
        case 'restriction_applied':
          final notice = _noticeOf(payload);
          if (notice == null) return;
          await partialBan?.applied(notice);
        case 'ban_lifted':
          await _lifted(payload);
      }
    } catch (e) {
      Methods.printLog('BanService.onEvent failed: $e');
    }
  }

  /// Back to normal after sign-out/switch: nothing restricted any more.
  static void clear() {
    partialBan?.clear();
    _lastSeq = 0;
    _lastBanned = null;
    realtimeStopped = false;
  }

  // Internals ---------------------------------------------------------------

  static BanNotice? _noticeOf(Map payload) {
    final ban = payload['ban'];
    return ban is Map ? BanNotice.fromBanMap(ban) : null;
  }

  static Future<void> _lifted(Map payload) async {
    final scope = payload['scope'];
    if (scope == BanNotice.scopeRestriction) {
      final name = payload['restriction'];
      partialBan?.lifted(name is String && name.isNotEmpty ? name : null);
      return;
    }
    partialBan?.clear();
    _lastBanned = null;
    await signOut();
  }

  // Defaults ----------------------------------------------------------------

  static void _defaultPresentBanned(BanNotice notice) {
    if (NavObserver.currentRoute.value == Routes.banned) return;
    navKey.currentContext?.pushNamedAndRemoveUntil(
      Routes.banned,
      arguments: notice,
    );
  }

  static Future<void> _defaultLeaveActiveSession() async {
    final context = navKey.currentContext;
    if (context == null) return;
    await ActiveSessions.leave(context);
  }
}

/// Acts on the partial bans (one blocked action, HTTP 377 and its events) the base does not handle itself. [refused] is an HTTP
/// refusal, [applied] the realtime event; [lifted] is one lifted ban (null: all of them) and [clear] a session change.
abstract interface class PartialBanHandler {
  void refused(BanNotice notice);
  Future<void> applied(BanNotice notice);
  void lifted(String? restriction);
  void clear();
}

import 'dart:convert';

import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/core/services/ban_service.dart';
import 'package:general/src/core/utils/cache/secure_token_store.dart';
import 'package:general/src/core/network/swallowed.dart';

/// What the server said about a ban, read once at the network layer so no page
/// has to recognise a banned response by itself.
///
/// One wire shape: `code: 'user_banned'` plus a `ban` object, on HTTP 403 for a
/// whole-app ban (`scope` account/device) and HTTP 377 for one blocked action
/// (`scope` restriction, a partial ban). The app decides by `code` and `ban.scope`, never by
/// the message text.
class BanNotice {
  const BanNotice({
    this.scope = scopeAccount,
    this.restriction,
    this.reason,
    this.bannedAt,
    this.expiresAt,
    this.isPermanent = false,
    this.support,
    this.message,
  });

  static const String code = 'user_banned';
  static const String scopeAccount = 'account';
  static const String scopeRestriction = 'restriction';

  final String scope;

  /// the name of the restricted action, as the server sends it — only for [isRestriction].
  final String? restriction;

  /// Moderator's reason in the request language, or null when none was kept.
  final String? reason;
  final DateTime? bannedAt;

  /// When the ban lifts, in local time. Null with [isPermanent] false means the
  /// server gave no usable date.
  final DateTime? expiresAt;

  /// True only when the server says `permanent: true`. A missing or unparsable
  /// date is never read as permanent: telling someone their ban never ends is
  /// the one claim that must not be a guess.
  final bool isPermanent;

  final BanSupport? support;

  /// The server's own sentence, shown for a restriction.
  final String? message;

  /// One action is blocked; the rest of the app keeps working.
  bool get isRestriction => scope == scopeRestriction;

  /// Returns a notice when the response is a ban refusal, else null. Safe on any
  /// body (HTML, string, null).
  static BanNotice? fromResponse(int? statusCode, dynamic data) {
    if (data is! Map || data['code'] != code) {
      return null;
    }
    return fromBanMap(
      data['ban'] is Map ? data['ban'] as Map : const {},
      message: data['message'],
    );
  }

  /// Reads the `ban` object, which is the same in an HTTP refusal and in the
  /// realtime event.
  static BanNotice fromBanMap(Map ban, {Object? message}) {
    String? text(Object? v) =>
        v is String && v.trim().isNotEmpty ? v.trim() : null;
    DateTime? date(Object? v) =>
        v is String ? DateTime.tryParse(v)?.toLocal() : null;
    final rawScope = ban['scope'];
    return BanNotice(
      scope: rawScope is String && rawScope.isNotEmpty
          ? rawScope
          : scopeAccount,
      restriction: text(ban['restriction']),
      reason: text(ban['reason']),
      bannedAt: date(ban['banned_at']),
      expiresAt: date(ban['expires_at']),
      isPermanent: ban['permanent'] == true,
      support: BanSupport.fromJson(ban['support']),
      message: text(message),
    );
  }
}

/// Where a banned user can reach customer support. Every field is optional; a
/// deployment with no support channel leaves all three empty and the screen shows
/// plain text with no button, and a field that is empty or unusable shows no button of its own.
class BanSupport {
  const BanSupport({this.phone, this.whatsapp, this.email});

  final String? phone;
  final String? whatsapp;
  final String? email;

  static BanSupport? fromJson(dynamic json) {
    if (json is! Map) return null;
    String? read(String key) {
      final v = json[key];
      return v is String && v.trim().isNotEmpty ? v.trim() : null;
    }

    final support = BanSupport(
      phone: read('phone'),
      whatsapp: read('whatsapp'),
      email: read('email'),
    );
    return support.phoneUri == null &&
            support.whatsappUri == null &&
            support.emailUri == null
        ? null
        : support;
  }

  /// A `tel:` link, only for a number of digits (a leading + allowed, spaces, dashes and brackets dropped): the value comes off the wire and
  /// must not be able to launch anything else.
  Uri? get phoneUri {
    final number = phone?.replaceAll(RegExp(r'[\s\-().]'), '') ?? '';
    return RegExp(r'^\+?[0-9]{5,15}$').hasMatch(number)
        ? Uri(scheme: 'tel', path: number)
        : null;
  }

  Uri? get whatsappUri {
    final digits = whatsapp?.replaceAll(RegExp(r'[^0-9]'), '') ?? '';
    return digits.isEmpty ? null : Uri.parse('https://wa.me/$digits');
  }

  Uri? get emailUri {
    final mail = email;
    return mail != null && RegExp(r'^[^\s@]+@[^\s@]+$').hasMatch(mail)
        ? Uri(scheme: 'mailto', path: mail)
        : null;
  }
}

/// A ban (or its lifting) as an FCM data message, which needs no realtime connection and arrives with the app open or in the background.
/// The push carries `data` as a JSON string: `{kind: 'ban_changed', type, seq, ban | scope + restriction}` (the same payload the realtime
/// event had). Open app: it goes to [BanService.onEvent], which also drops a stale `seq`. Background (a separate isolate where nothing of the
/// app is alive): a whole-account ban, or the lifting of one, ends the local session, so the next launch starts at sign-in, where the server
/// answers with the ban; a partial ban has nothing to do without the app. The HTTP refusal stays as the guarantee in every case.
abstract final class BanPush {
  const BanPush._();

  static const String kind = 'ban_changed';

  static final PushKind pushKind = PushKind(
    kind,
    onReceived: (data) => onForeground(data),
    onBackground: onBackground,
  );

  /// The event payload inside the push (`kind` removed), or null when it is not a ban push or its JSON is corrupt.
  static Map<String, dynamic>? payloadOf(Map<String, dynamic> data) {
    final raw = data['data'];
    if (raw is! String || raw.isEmpty) return null;
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! Map || decoded['kind'] != kind) return null;
      return {
        for (final entry in decoded.entries)
          if (entry.key is String && entry.key != 'kind')
            entry.key as String: entry.value,
      };
    } catch (_) {
      return null;
    }
  }

  /// Highest `seq` of a ban push handled on this device, kept on disk because the background isolate shares no memory with the app. A push
  /// whose `seq` is not above it is stale (delivery is not ordered): a late `ban_lifted` must never undo a newer `account_banned`.
  static const String seqKey = 'ban_push_last_seq';

  /// Where that number is kept (a test replaces them).
  static Future<int> Function() readSeq = _readSeq;
  static Future<void> Function(int seq) writeSeq = _writeSeq;

  static Future<int> _readSeq() async =>
      int.tryParse(await SecureTokenStore.readSecret(seqKey) ?? '') ?? 0;

  static Future<void> _writeSeq(int seq) =>
      SecureTokenStore.writeSecret(seqKey, '$seq');

  static int _seqOf(Map<String, dynamic> payload) =>
      (payload['seq'] as num?)?.toInt() ?? 0;

  static Future<void> _remember(int seq) async {
    try {
      if (seq > await readSeq()) await writeSeq(seq);
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'BanPush._remember');
      // an unreadable store only costs the stale-push check
    }
  }

  static void onForeground(Map<String, dynamic> data) {
    final payload = payloadOf(data);
    if (payload == null) return;
    _remember(_seqOf(payload));
    BanService.onEvent(payload);
  }

  static Future<void> onBackground(Map<String, dynamic> data) async {
    final payload = payloadOf(data);
    if (payload == null) return;
    final seq = _seqOf(payload);
    if (seq != 0) {
      try {
        if (seq <= await readSeq()) return;
        await writeSeq(seq);
      } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'BanPush.onBackground.seq');
        // no readable store: handled below without the stale check
      }
    }
    final type = payload['type'];
    final endsSession = type == 'account_banned' ||
        (type == 'ban_lifted' && payload['scope'] != BanNotice.scopeRestriction);
    if (!endsSession) return;
    try {
      await SecureTokenStore.clearPrimaryToken();
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'BanPush.onBackground.clearToken');
      // the next request is refused with the ban anyway
    }
  }
}

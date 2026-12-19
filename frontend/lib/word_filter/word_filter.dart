import 'dart:convert';

import 'package:http/http.dart' as http;

/// Word Filter 1.1.10 — التطبيق يفحص بنفس قائمة السيرفر
/// (GET bad-words، كل اللغات مرة واحدة) قبل الإرسال، كلمة كاملة
/// (والصينية/اليابانية داخل النص) مع نفس التطبيع، ونص الرفض بحسب
/// الحقل كما في i18n الحزمة. السيرفر يرفض أيضًا (422) — هذا فحص
/// مبكر فقط، لا بديل عنه.
class WordFilter {
  static const _apiBase = String.fromEnvironment('HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1');
  static List<RegExp> _patterns = const [];
  static DateTime? _loadedAt;
  static Future<void>? _loading;

  static String _normalize(String text) =>
      text.replaceAll(RegExp(r'[\u200B-\u200F\u202A-\u202E\u2060\uFEFF\u0640\u064B-\u0652]'), '');

  static Future<void> ensureLoaded() {
    if (_loadedAt != null &&
        DateTime.now().difference(_loadedAt!) < const Duration(minutes: 30)) {
      return Future.value();
    }
    return _loading ??= _load().whenComplete(() => _loading = null);
  }

  static Future<void> _load() async {
    try {
      final r = await http
          .get(Uri.parse('$_apiBase/bad-words'))
          .timeout(const Duration(seconds: 12));
      final d = jsonDecode(r.body);
      final words = <String>[
        for (final w in ((d is Map ? d['data'] : null) as List? ?? const []))
          if (w.toString().trim().isNotEmpty) w.toString().trim(),
      ];
      final bounded = <String>[];
      final inside = <String>[];
      final unspaced = RegExp(r'[\u4E00-\u9FFF\u3040-\u30FF]');
      for (final w in words) {
        final word = _normalize(w);
        if (word.isEmpty) continue;
        (unspaced.hasMatch(word) ? inside : bounded).add(RegExp.escape(word));
      }
      final patterns = <RegExp>[];
      for (var i = 0; i < bounded.length; i += 400) {
        final chunk = bounded.skip(i).take(400).join('|');
        patterns.add(RegExp('(?<![\\p{L}\\p{N}])(?:$chunk)(?![\\p{L}\\p{N}])',
            caseSensitive: false, unicode: true));
      }
      if (inside.isNotEmpty) {
        patterns.add(RegExp('(?:${inside.join('|')})',
            caseSensitive: false, unicode: true));
      }
      _patterns = patterns;
      _loadedAt = DateTime.now();
    } catch (_) {
      // بلا قائمة لا يُحجب النص محليًا؛ السيرفر هو الحارس.
    }
  }

  /// الكلمة الممنوعة في النص أو null.
  static String? find(String text) {
    final normalized = _normalize(text);
    for (final pattern in _patterns) {
      final m = pattern.firstMatch(normalized);
      if (m != null) return m.group(0);
    }
    return null;
  }

  /// نص الرفض بحسب الحقل (message/generic/name/comment/reel/moment)
  /// أو null إن كان النص نظيفًا.
  static Future<String?> refusal(String text, String kind) async {
    await ensureLoaded();
    final word = find(text);
    if (word == null) return null;
    return switch (kind) {
      'message' => 'لم تُرسل رسالتك: كلمة «$word» غير مسموح بها.',
      'name' => 'الاسم فيه كلمة غير مسموح بها: «$word». عدّلها من فضلك.',
      'comment' => 'لم يُنشر تعليقك: كلمة «$word» غير مسموح بها.',
      'reel' => 'لم يُنشر الريل: كلمة «$word» غير مسموح بها في وصفه.',
      'moment' => 'لم تُنشر لحظتك: كلمة «$word» غير مسموح بها.',
      _ => 'كلمة «$word» غير مسموح بها هنا. عدّلها وحاول مرة أخرى.',
    };
  }
}

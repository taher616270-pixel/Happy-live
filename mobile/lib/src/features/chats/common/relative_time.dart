import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/presentation/chat_day_separator.dart';
import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/core/language/app_language.dart';

class RelativeTime {
  const RelativeTime._();

  /// The one clock face of the chat: hours and minutes, no seconds, in the language's own digits and am/pm.
  static const String clockFormat = 'h:mm a';

  /// [dt] on the clock face in the language's own letters. A right-to-left language whose am/pm is Latin (Urdu, Hebrew) would draw
  /// `10:46 PM` as `PM 10:46`, the runs in reverse order; a left-to-right isolate keeps the clock the way it is read.
  static String clock(DateTime dt, {String format = clockFormat}) {
    final face = DateFormat(format, AppLanguage.dateLocale).format(dt);
    return AppLanguage.isRtl && RegExp('[A-Za-z]').hasMatch(face) ? '\u2066$face\u2069' : face;
  }

  static String fromMs(int ms) {
    final dt = DateTime.fromMillisecondsSinceEpoch(ms);
    final now = DateTime.now();
    final diff = now.difference(dt);

    if (diff.inMinutes < 1) return ChatStrings.timeNow.tr();
    if (_sameDay(dt, now)) return clock(dt);
    if (_sameDay(dt, now.subtract(const Duration(days: 1)))) {
      return StringManager.yesterday.tr();
    }
    final days = DateTime(now.year, now.month, now.day).difference(DateTime(dt.year, dt.month, dt.day)).inDays;
    if (days >= 2 && days <= 6) return chatWeekdayLabel(dt.weekday);
    return DateFormat('yyyy/MM/dd', AppLanguage.dateLocale).format(dt);
  }

  static String? fromIso(String? iso) {
    if (iso == null || iso.trim().isEmpty) return null;
    final dt = DateTime.tryParse(iso);
    if (dt == null) return null;
    return fromMs(dt.millisecondsSinceEpoch);
  }

  static bool _sameDay(DateTime a, DateTime b) =>
      a.year == b.year && a.month == b.month && a.day == b.day;
}

class ChatTime {
  const ChatTime._();

  /// A time the server already put on the device's clock (the `tz` header): a label ("2:47:35 PM", "Yesterday", "2026-10-25") stays as it is,
  /// and a full stamp is read as the device's own wall clock when it has no zone (or moved to local when it has one), never as UTC.
  static String label(String raw, {String format = RelativeTime.clockFormat}) {
    final text = raw.trim();
    if (text.isEmpty) return '';
    if (!RegExp(r'^\d{4}-\d{2}-\d{2}[T ]\d{1,2}:\d{2}').hasMatch(text)) return text;
    final date = Methods.parseDeviceZoned(text);
    return date == null ? text : RelativeTime.clock(date, format: format);
  }
}

class RelativeTimeTicker extends ChangeNotifier {
  RelativeTimeTicker._();

  static final RelativeTimeTicker instance = RelativeTimeTicker._();

  static const Duration _interval = Duration(seconds: 30);

  Timer? _timer;

  void _start() {
    _timer ??= Timer.periodic(_interval, (_) => notifyListeners());
  }

  void _stop() {
    _timer?.cancel();
    _timer = null;
  }

  @override
  void addListener(VoidCallback listener) {
    super.addListener(listener);
    _start();
  }

  @override
  void removeListener(VoidCallback listener) {
    super.removeListener(listener);
    if (!hasListeners) _stop();
  }
}

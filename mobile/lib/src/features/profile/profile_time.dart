import 'package:general/src/core/index.dart';
import 'package:intl/intl.dart' as intl;

/// Every time the profile shows is read on the phone's own clock. A server time carries its zone (`2026-11-02T03:06:00+00:00`) and is an
/// instant; one that carries none is UTC (the server keeps its clocks in UTC). Lists the server already moved to the phone's zone by the
/// `tz` header (the visitors' `visit_time`) are read as they are, by [localWallClock].
abstract final class ProfileTime {
  static final RegExp _zone = RegExp(r'(Z|[+-]\d{2}(:?\d{2})?)$', caseSensitive: false);

  /// The instant [raw] names (null when it is empty or not a time).
  static DateTime? instant(String? raw) {
    final text = (raw ?? '').trim();
    if (text.isEmpty) return null;
    final spaced = text.contains('T') ? text : text.replaceFirst(' ', 'T');
    final parsed = DateTime.tryParse(_zone.hasMatch(spaced) ? spaced : '${spaced}Z');
    return parsed?.toUtc();
  }

  /// A time the server wrote in the phone's zone already (no zone in it): the wall clock as it stands.
  static DateTime? localWallClock(String? raw) {
    final text = (raw ?? '').trim();
    return text.isEmpty ? null : DateTime.tryParse(text);
  }

  /// "5:05 AM" today, "Yesterday 5:05 AM" the day before, "2026/10/31 5:05 AM" before that. [deviceOffset] stands in for the phone's zone
  /// (tests); on a phone it is the zone [DateTime.toLocal] finds.
  static String lastSeen(DateTime at, {DateTime? now, Duration? deviceOffset}) {
    final DateTime shown = deviceOffset == null ? at.toLocal() : at.toUtc().add(deviceOffset);
    final DateTime reference = now ?? DateTime.now();
    final DateTime today = deviceOffset == null ? reference.toLocal() : reference.toUtc().add(deviceOffset);
    final clock = intl.DateFormat('h:mm a', AppLanguage.code).format(shown);
    final int days = DateTime.utc(today.year, today.month, today.day).difference(DateTime.utc(shown.year, shown.month, shown.day)).inDays;
    if (days <= 0) return clock;
    if (days == 1) return '${StringManager.yesterday.tr()} $clock';
    return '${intl.DateFormat('yyyy/MM/dd', AppLanguage.code).format(shown)} $clock';
  }
}

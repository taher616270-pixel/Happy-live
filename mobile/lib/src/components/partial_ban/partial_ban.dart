import 'dart:async';

import 'package:general/src/components/partial_ban/ban_restriction_sheet.dart';
import 'package:general/src/core/index.dart';

/// What the server restricted for this person (`restrictions`: name -> when it ends, null = no known end), kept while the app runs. The
/// base's ban service hands every partial ban here ([handler]); a feature asks [isRestricted] / [writeLocked], or acts when one of its
/// restrictions is applied ([onRestricted]).
abstract final class PartialBan {
  const PartialBan._();

  /// The restriction that locks a message composer.
  static const String write = 'write';

  static final ValueNotifier<Map<String, DateTime?>> restrictions =
      ValueNotifier(const {});

  /// True while the user has an active `write` restriction. A message composer listens to this.
  static final ValueNotifier<bool> writeLocked = ValueNotifier(false);

  static final Map<String, Timer> _expiry = {};

  /// What a feature does when one of its restrictions is applied (a restriction that needs more than the sheet).
  static final Map<String, Future<void> Function()> _onRestricted = {};
  static void onRestricted(String restriction, Future<void> Function() handler) =>
      _onRestricted[restriction] = handler;

  static void Function(BanNotice notice) presentRestriction = _defaultPresent;

  static const PartialBanHandler handler = _Handler();

  static bool isRestricted(String restriction, {DateTime? now}) {
    final map = restrictions.value;
    if (!map.containsKey(restriction)) return false;
    final end = map[restriction];
    return end == null || (now ?? DateTime.now()).isBefore(end);
  }

  static void _apply(BanNotice notice) {
    final name = notice.restriction;
    if (name != null) {
      _set(name, notice.isPermanent ? null : notice.expiresAt);
    }
    presentRestriction(notice);
  }

  static void _clearAll() {
    for (final t in _expiry.values) {
      t.cancel();
    }
    _expiry.clear();
    restrictions.value = const {};
    writeLocked.value = false;
  }

  static void _set(String name, DateTime? end) {
    _expiry.remove(name)?.cancel();
    restrictions.value = {...restrictions.value, name: end};
    if (end != null) {
      final left = end.difference(DateTime.now());
      if (!left.isNegative) {
        _expiry[name] = Timer(left, () => _remove(name));
      }
    }
    writeLocked.value = isRestricted(write);
  }

  static void _remove(String name) {
    _expiry.remove(name)?.cancel();
    final next = {...restrictions.value}..remove(name);
    restrictions.value = next;
    writeLocked.value = isRestricted(write);
  }

  static bool _sheetOpen = false;

  /// One bottom sheet per burst of refusals for a blocked action; the app underneath keeps working.
  static void _defaultPresent(BanNotice notice) {
    final context = navKey.currentContext;
    if (_sheetOpen || context == null) return;
    _sheetOpen = true;
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: ColorManager.transparent,
      isScrollControlled: true,
      builder: (_) => BanRestrictionSheet(notice: notice),
    ).whenComplete(() => _sheetOpen = false);
  }
}

class _Handler implements PartialBanHandler {
  const _Handler();

  @override
  void refused(BanNotice notice) => PartialBan._apply(notice);

  @override
  Future<void> applied(BanNotice notice) async {
    PartialBan._apply(notice);
    await PartialBan._onRestricted[notice.restriction]?.call();
  }

  @override
  void lifted(String? restriction) =>
      restriction == null ? PartialBan._clearAll() : PartialBan._remove(restriction);

  @override
  void clear() => PartialBan._clearAll();
}

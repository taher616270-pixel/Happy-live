import 'package:general/src/features/agency/agency_strings.dart';
import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/monthly_data_item_widget.dart';

/// Live countdown to the end of the host's CURRENT target window, shown in the
/// host center next to the mic-time card.
///
/// The end instant comes from the server (`period_end`, ISO-8601) — never
/// computed on the device: the phone's timezone is not the agency's, and the
/// window length (daily / weekly / 15 days / monthly) is a panel setting the
/// app has no copy of. The same widget therefore covers all four periods with
/// no per-period branch: under a day it shows `HH:MM:SS`, above it prepends the
/// whole days.
///
/// An older server omits `period_end`; [canShow] is false then and the caller
/// renders nothing, exactly like the period badge on the target card. It is
/// also false for an already-elapsed window (stale payload), so a frozen
/// 00:00:00 never sits next to live figures. A window that runs out while the
/// host is watching clamps to 00:00:00 and stops ticking instead of vanishing,
/// which would shift the layout under the user's finger.
class TargetWindowCountdownCard extends StatefulWidget {
  final DateTime periodEnd;

  const TargetWindowCountdownCard({super.key, required this.periodEnd});

  static bool canShow(DateTime? periodEnd) =>
      periodEnd != null && periodEnd.isAfter(DateTime.now());

  @override
  State<TargetWindowCountdownCard> createState() =>
      _TargetWindowCountdownCardState();
}

class _TargetWindowCountdownCardState extends State<TargetWindowCountdownCard> {
  Timer? _timer;
  late Duration _remaining;

  @override
  void initState() {
    super.initState();
    _remaining = _computeRemaining();
    _startTimer();
  }

  @override
  void didUpdateWidget(covariant TargetWindowCountdownCard oldWidget) {
    super.didUpdateWidget(oldWidget);
    // A refresh can move the window (the previous one ended, or an admin
    // changed the target period) — restart against the new end instant.
    if (oldWidget.periodEnd != widget.periodEnd) {
      _remaining = _computeRemaining();
      _startTimer();
    }
  }

  /// Recomputed from the wall clock on every tick rather than subtracting one
  /// second, so a paused/throttled timer (backgrounded app) resumes on the
  /// correct value instead of drifting behind.
  Duration _computeRemaining() {
    final diff = widget.periodEnd.difference(DateTime.now());
    return diff.isNegative ? Duration.zero : diff;
  }

  void _startTimer() {
    _timer?.cancel();
    if (_remaining == Duration.zero) return;
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      final next = _computeRemaining();
      if (next == _remaining) return;
      setState(() => _remaining = next);
      if (next == Duration.zero) _timer?.cancel();
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _timer = null;
    super.dispose();
  }

  static String _twoDigits(int value) => value.toString().padLeft(2, '0');

  String _formatted() {
    final clock =
        '${_twoDigits(_remaining.inHours % 24)}:'
        '${_twoDigits(_remaining.inMinutes % 60)}:'
        '${_twoDigits(_remaining.inSeconds % 60)}';
    final days = _remaining.inDays;
    if (days <= 0) return clock;
    return AgencyStrings.remainingDaysAndTime.tr(
      namedArgs: {'days': '$days', 'time': clock},
    );
  }

  @override
  Widget build(BuildContext context) {
    return MonthlyDataItemWidget(
      title: AgencyStrings.targetTimeRemaining.tr(),
      value: _formatted(),
      textColor: ColorManager.primary,
      icon: Icon(
        Icons.hourglass_bottom_rounded,
        color: ColorManager.primary,
        size: 24.h,
      ),
    );
  }
}

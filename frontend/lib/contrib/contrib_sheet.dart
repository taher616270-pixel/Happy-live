import 'dart:async';

import 'package:flutter/material.dart';

import 'contrib_models.dart';
import 'contrib_podium.dart';
import 'contrib_widgets.dart';

/// The TGParty room rank centre (`rank_room_page.dart`): a sheet
/// `height / 1.25` in the pack's plum, the daily/weekly/monthly
/// pill tabs (`tab_bar_body.dart`), the top-three podium, the rest
/// of the board (`users_body.dart` + `user_info_rank_widget.dart`)
/// and the reader's own bar pinned at the bottom
/// (`user_profile_body.dart`).
Future<void> showContribSheet(
  BuildContext context, {
  required Future<ContribData> Function(ContribPeriod period) loader,
}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    barrierColor: Colors.black.withValues(alpha: 0.58),
    builder: (_) => ContribSheet(loader: loader),
  );
}

class ContribSheet extends StatefulWidget {
  const ContribSheet({super.key, required this.loader});

  final Future<ContribData> Function(ContribPeriod period) loader;

  @override
  State<ContribSheet> createState() => _ContribSheetState();
}

class _ContribSheetState extends State<ContribSheet> {
  static const _periods = <ContribPeriod>[
    ContribPeriod.daily,
    ContribPeriod.weekly,
    ContribPeriod.monthly,
  ];
  static const _labels = <String>['يومي', 'أسبوعي', 'شهري'];

  ContribPeriod _period = ContribPeriod.daily;
  final Map<ContribPeriod, ContribData> _cache = {};
  Object? _error;
  bool _loading = true;

  ContribData? get _data => _cache[_period];

  @override
  void initState() {
    super.initState();
    unawaited(_load());
  }

  Future<void> _load({bool refresh = false}) async {
    final period = _period;
    if (!refresh && _cache.containsKey(period)) {
      setState(() {
        _loading = false;
        _error = null;
      });
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final result = await widget.loader(period);
      if (!mounted) return;
      setState(() {
        _cache[period] = result;
        if (_period == period) _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        if (_period == period) {
          _error = error;
          _loading = false;
        }
      });
    }
  }

  void _select(ContribPeriod period) {
    if (_period == period) return;
    setState(() => _period = period);
    unawaited(_load());
  }

  @override
  Widget build(BuildContext context) {
    final data = _data;
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Container(
        height: MediaQuery.sizeOf(context).height / 1.25,
        width: MediaQuery.sizeOf(context).width,
        decoration: const BoxDecoration(
          color: ContribColors.sheet,
          borderRadius: BorderRadius.only(
            topLeft: Radius.circular(13),
            topRight: Radius.circular(13),
          ),
        ),
        child: Column(
          children: [
            const SizedBox(height: 12),
            _PeriodTabs(
              labels: _labels,
              selected: _periods.indexOf(_period),
              onSelect: (index) => _select(_periods[index]),
            ),
            Expanded(
              child: Stack(
                children: [
                  Positioned.fill(child: _body(data)),
                  if (data?.me != null)
                    Positioned(
                      left: 0,
                      right: 0,
                      bottom: 0,
                      child: _MeBar(entry: data!.me!, rank: data.myRank),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _body(ContribData? data) {
    if (_loading && data == null) {
      return const Center(
        child: CircularProgressIndicator(
          color: ContribColors.gold,
          strokeWidth: 2.5,
        ),
      );
    }
    if (_error != null && data == null) {
      return _SheetMessage(
        title: 'تعذر تحميل الترتيب',
        subtitle: 'تحقق من الاتصال ثم حاول مرة أخرى',
        onRetry: () => unawaited(_load(refresh: true)),
      );
    }
    if (data == null || data.entries.isEmpty) {
      final (title, subtitle) = switch (_period) {
        ContribPeriod.daily => (
            'لا يوجد مستخدمون متصدرون اليوم بعد!',
            'سيتحدث الترتيب كلما انضم مستخدمون أكثر!'
          ),
        ContribPeriod.weekly => (
            'لا يوجد مستخدمون متصدرون هذا الأسبوع بعد!',
            'سيتحدث الترتيب الأسبوعي قريبًا!'
          ),
        ContribPeriod.monthly => (
            'لا يوجد مستخدمون متصدرون هذا الشهر بعد!',
            'الترتيب الشهري قيد التحديث، عد قريبًا!'
          ),
      };
      return _SheetMessage(
        title: title,
        subtitle: subtitle,
        onRetry: () => unawaited(_load(refresh: true)),
      );
    }
    final entries = data.entries;
    return RefreshIndicator(
      color: ContribColors.gold,
      backgroundColor: ContribColors.sheet,
      onRefresh: () => _load(refresh: true),
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverToBoxAdapter(
            child: ContribPodium(top: entries.take(3).toList()),
          ),
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(10, 0, 10, 10),
            sliver: SliverList.builder(
              itemCount: entries.length > 3 ? entries.length - 3 : 0,
              itemBuilder: (context, index) => _RankRow(
                rank: index + 4,
                entry: entries[index + 3],
              ),
            ),
          ),
          // Room for the reader's pinned bar, as in the pack.
          const SliverToBoxAdapter(child: SizedBox(height: 55)),
        ],
      ),
    );
  }
}

/// `tab_bar_body.dart`: the period pill — a black 15% track, the
/// chosen period on a white pill in black bold, the rest white 70%.
class _PeriodTabs extends StatelessWidget {
  const _PeriodTabs({
    required this.labels,
    required this.selected,
    required this.onSelect,
  });

  final List<String> labels;
  final int selected;
  final ValueChanged<int> onSelect;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 40,
      margin: const EdgeInsets.symmetric(horizontal: 20),
      padding: const EdgeInsets.symmetric(vertical: 3, horizontal: 3),
      decoration: BoxDecoration(
        color: Colors.black.withValues(alpha: 0.15),
        borderRadius: BorderRadius.circular(30),
      ),
      child: Row(
        children: [
          for (var i = 0; i < labels.length; i++)
            Expanded(
              child: GestureDetector(
                onTap: () => onSelect(i),
                behavior: HitTestBehavior.opaque,
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 200),
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: selected == i ? Colors.white : Colors.transparent,
                    borderRadius: BorderRadius.circular(30),
                  ),
                  child: Text(
                    labels[i],
                    style: TextStyle(
                      color: selected == i
                          ? Colors.black
                          : Colors.white.withValues(alpha: 0.7),
                      fontSize: 15,
                      fontWeight:
                          selected == i ? FontWeight.bold : FontWeight.w600,
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// `user_info_rank_widget.dart`: place, face, name over the mini
/// identity row, and the amount at the end.
class _RankRow extends StatelessWidget {
  const _RankRow({required this.rank, required this.entry});

  final int rank;
  final ContribEntry entry;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 5),
      margin: const EdgeInsets.only(bottom: 6),
      decoration: BoxDecoration(borderRadius: BorderRadius.circular(5)),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Text(
            '$rank',
            textAlign: TextAlign.center,
            style: const TextStyle(
              color: Colors.white,
              fontSize: 14,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(width: 8),
          ContribAvatar(entry: entry, size: 44),
          const SizedBox(width: 16),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Text(
                  entry.name.trim(),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 14,
                    fontWeight: FontWeight.bold,
                  ),
                ),
                if (entry.hasIdentity || entry.userCode.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      ContribIdentityRow(entry: entry),
                      if (entry.userCode.isNotEmpty) ...[
                        if (entry.hasIdentity) const SizedBox(width: 6),
                        Text(
                          'ID: ${entry.userCode}',
                          style: TextStyle(
                            color: Colors.white.withValues(alpha: 0.6),
                            fontSize: 10,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                    ],
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(width: 4),
          ContribAmount(amount: entry.amount),
        ],
      ),
    );
  }
}

/// `user_profile_body.dart`: the reader's own bar pinned to the
/// bottom of the board — «مساهمتك», the place when ranked, face,
/// name, and the amount at the end.
class _MeBar extends StatelessWidget {
  const _MeBar({required this.entry, required this.rank});

  final ContribEntry entry;
  final int? rank;

  @override
  Widget build(BuildContext context) {
    final name = entry.name.trim().isNotEmpty
        ? entry.name.trim()
        : entry.userCode;
    return Container(
      height: 80,
      padding: const EdgeInsets.symmetric(horizontal: 20),
      decoration: const BoxDecoration(
        color: ContribColors.sheet,
        borderRadius: BorderRadius.only(
          topRight: Radius.circular(20),
          topLeft: Radius.circular(20),
        ),
        boxShadow: [
          BoxShadow(
            color: Color(0x66000000),
            blurRadius: 12,
            offset: Offset(0, -2),
          ),
        ],
      ),
      child: Row(
        children: [
          const Text(
            'مساهمتك',
            style: TextStyle(
              color: Colors.white,
              fontSize: 14,
              fontWeight: FontWeight.bold,
            ),
          ),
          if (rank != null) ...[
            const SizedBox(width: 4),
            Text(
              '$rank',
              style: const TextStyle(
                color: Colors.white,
                fontSize: 14,
                fontWeight: FontWeight.bold,
              ),
            ),
          ],
          const SizedBox(width: 8),
          ContribAvatar(entry: entry, size: 40),
          const SizedBox(width: 12),
          ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 140, minWidth: 5),
            child: Text(
              name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                color: Colors.white,
                fontSize: 14,
                fontWeight: FontWeight.bold,
              ),
            ),
          ),
          Expanded(
            child: Align(
              alignment: AlignmentDirectional.centerEnd,
              child: ContribAmount(
                amount: entry.amount,
                color: Colors.white,
                coinSize: 18,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// The empty / failed board (`AppAsyncView` in the pack): a title,
/// a line under it, and a retry.
class _SheetMessage extends StatelessWidget {
  const _SheetMessage({
    required this.title,
    required this.subtitle,
    required this.onRetry,
  });

  final String title;
  final String subtitle;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 32),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              title,
              textAlign: TextAlign.center,
              style: const TextStyle(
                color: Colors.white,
                fontSize: 15,
                fontWeight: FontWeight.bold,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              subtitle,
              textAlign: TextAlign.center,
              style: TextStyle(
                color: Colors.white.withValues(alpha: 0.7),
                fontSize: 13,
              ),
            ),
            const SizedBox(height: 16),
            TextButton.icon(
              onPressed: onRetry,
              icon: const Icon(Icons.refresh_rounded,
                  color: ContribColors.gold, size: 18),
              label: const Text(
                'إعادة المحاولة',
                style: TextStyle(color: ContribColors.gold),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

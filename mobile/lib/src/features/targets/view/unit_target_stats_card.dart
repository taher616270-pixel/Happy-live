import 'package:general/src/features/targets/targets_strings.dart';
import 'package:general/src/features/agency/agency_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/targets/domain/unit_target_stats_entity.dart';

/// The host-center card under the unit target system, in place of the tier
/// ladder card: what one unit is worth, then the diamonds the host achieved
/// and the dollars his units paid, for today / this week / this month.
///
/// Statistics only. There is no progress bar and no countdown: a unit has no
/// period, and every dollar shown here reached the wallet the moment its unit
/// completed.
class UnitTargetStatsCard extends StatefulWidget {
  final UnitTargetStatsEntity stats;

  const UnitTargetStatsCard({super.key, required this.stats});

  @override
  State<UnitTargetStatsCard> createState() => _UnitTargetStatsCardState();
}

class _UnitTargetStatsCardState extends State<UnitTargetStatsCard>
    with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(length: 3, vsync: this)
    ..addListener(() {
      if (!_tabs.indexIsChanging) setState(() {});
    });

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  UnitTargetWindowEntity get _window => switch (_tabs.index) {
    0 => widget.stats.today,
    1 => widget.stats.week,
    _ => widget.stats.month,
  };

  @override
  Widget build(BuildContext context) {
    final window = _window;

    return Padding(
      padding: context.paddingSymmetric(horizontal: 15),
      child: Container(
        width: double.infinity,
        padding: context.paddingAll(14),
        decoration: BoxDecoration(
          color: ColorManager.surfaceCardColor,
          borderRadius: 12.radius,
          border: Border.all(
            color: ColorManager.primary.withValues(alpha: 0.15),
          ),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Image.asset(
                  AgencyAssets.agencydiamond,
                  height: 22.h,
                  width: 22.h,
                ),
                8.wBox,
                Expanded(
                  child: TextWidget(
                    TargetsStrings.unitTarget.tr(),
                    isTranslate: false,
                    style: context.bodyMedium.bold.colorExt(
                      ColorManager.textPrimary,
                    ),
                  ),
                ),
              ],
            ),
            8.hBox,
            TextWidget(
              TargetsStrings.unitRate.tr(
                namedArgs: {
                  // a unit's definition: always in full, like a price (BdFormat.rate)
                  'diamonds': AppNum.full(widget.stats.unitDiamonds),
                  'amount': formatRateAmount(widget.stats.hostAmountPerUnit),
                },
              ),
              key: const Key('unit-target-rate'),
              isTranslate: false,
              style: context.bodyMedium
                  .size(13)
                  .w600
                  .colorExt(ColorManager.role.tertiary),
            ),
            12.hBox,
            AppTabBar(
              controller: _tabs,
              variant: AppTabBarVariant.pill,
              tabs: [
                Text(StringManager.today.tr()),
                Text(TargetsStrings.thisWeek.tr()),
                Text(TargetsStrings.thisMonth.tr()),
              ],
            ),
            12.hBox,
            _StatRow(
              key: const Key('unit-target-diamonds'),
              icon: AgencyAssets.agencydiamond,
              label: TargetsStrings.diamondsAchieved.tr(),
              value: formatDiamonds(window.diamonds),
              color: ColorManager.role.tertiary,
            ),
            8.hBox,
            _StatRow(
              key: const Key('unit-target-dollars'),
              icon: AgencyAssets.dollar1,
              label: TargetsStrings.dollarsEarned.tr(),
              value: '\$${formatDollars(window.dollars)}',
              color: AppRole.success,
            ),
          ],
        ),
      ),
    );
  }
}

/// Achieved diamonds: 25400 -> "25,400", 5964575 -> "5.9M" ([AppNum.adaptive], cut: the
/// card never shows more than the host reached).
String formatDiamonds(int diamonds) => AppNum.adaptive(diamonds, floor: true);

/// "894.0000" -> "894.00", "7.8333" -> "7.83". Cut, never rounded up: the
/// card must not show a cent the wallet did not receive. From 100,000 the
/// short form shows instead, cut as well ("999.9K", never "1M").
String formatDollars(String amount) {
  final parts = amount.trim().split('.');
  final whole = int.tryParse(parts.first) ?? 0;
  if (whole.abs() >= AppNum.compactFrom) return AppNum.compact(whole, floor: true);
  final cents = (parts.length > 1 ? parts[1] : '')
      .padRight(2, '0')
      .substring(0, 2);
  return '${AppNum.full(whole)}.$cents';
}

/// A unit's price as the policy states it: "1.0000" -> "1", "2.5000" -> "2.5".
String formatRateAmount(String amount) {
  final trimmed = amount.trim();
  if (!trimmed.contains('.')) return trimmed;
  final stripped = trimmed.replaceFirst(RegExp(r'0+$'), '');
  return stripped.endsWith('.')
      ? stripped.substring(0, stripped.length - 1)
      : stripped;
}

class _StatRow extends StatelessWidget {
  final String icon;
  final String label;
  final String value;
  final Color color;

  const _StatRow({
    super.key,
    required this.icon,
    required this.label,
    required this.value,
    required this.color,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: context.paddingSymmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: ColorManager.scaffoldBgAlt,
        borderRadius: 10.radius,
        border: Border.all(color: color.withValues(alpha: 0.15)),
      ),
      child: Row(
        children: [
          Image.asset(icon, height: 20.h, width: 20.h),
          8.wBox,
          Expanded(
            child: TextWidget(
              label,
              isTranslate: false,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: context.bodyMedium
                  .size(12)
                  .colorExt(ColorManager.secondaryText),
            ),
          ),
          TextWidget(
            value,
            isTranslate: false,
            style: context.bodyMedium.size(15).w700.colorExt(color),
          ),
        ],
      ),
    );
  }
}

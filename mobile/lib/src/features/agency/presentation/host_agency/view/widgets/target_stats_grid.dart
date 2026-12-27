import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/agency_colors.dart';
import 'package:general/src/features/agency/agency_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/agency_target_entity.dart';

/// The six public figures of an agency target — diamonds, dollar value, hours,
/// days, moments and reels — laid out as two rows of three tiles. Shared by the
/// host-center "Achieved Target" card and each row of the "Targets" roster so
/// both read identically. Deliberately carries NO conversion rate / host share.
class TargetStatsGrid extends StatelessWidget {
  final AgencyTargetEntity? target;

  const TargetStatsGrid({super.key, required this.target});

  @override
  Widget build(BuildContext context) {
    final t = target;
    return Column(
      children: [
        Row(
          children: [
            _TargetStatTile(
              icon: AgencyAssets.agencydiamond,
              label: AgencyStrings.diamonds.tr(),
              value: AppNum.adaptive(t?.diamonds ?? '0'),
              color: ColorManager.role.tertiary,
            ),
            8.wBox,
            _TargetStatTile(
              icon: AgencyAssets.dollar1,
              label: AgencyStrings.usd.tr(),
              value:
                  '${AppNum.adaptive(t?.dollarValue ?? 0, maxFractionDigits: 2)}\$',
              color: AppRole.success,
            ),
            8.wBox,
            _TargetStatTile(
              icon: AgencyAssets.agencyclock,
              label: AgencyStrings.hours.tr(),
              value: '${t?.hours ?? 0}',
              color: AppRole.info,
            ),
          ],
        ),
        8.hBox,
        Row(
          children: [
            _TargetStatTile(
              icon: AgencyAssets.agencycalendar,
              label: StringManager.days.tr(),
              value: '${t?.days ?? 0}',
              color: AgencyColors.darkPink,
            ),
            8.wBox,
            _TargetStatTile(
              icon: AgencyAssets.momentIcon,
              label: AgencyStrings.momentTarget.tr(),
              value: '${t?.moment ?? 0}',
              color: AppRole.orange,
            ),
            8.wBox,
            _TargetStatTile(
              icon: AgencyAssets.icReel,
              label: AgencyStrings.reels.tr(),
              value: '${t?.reel ?? 0}',
              color: AgencyColors.gold3,
            ),
          ],
        ),
      ],
    );
  }
}

class _TargetStatTile extends StatelessWidget {
  final String icon;
  final String label;
  final String value;
  final Color color;

  const _TargetStatTile({
    required this.icon,
    required this.label,
    required this.value,
    required this.color,
  });

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: context.paddingSymmetric(horizontal: 6, vertical: 10),
        decoration: BoxDecoration(
          color: ColorManager.scaffoldBgAlt,
          borderRadius: 10.radius,
          border: Border.all(color: color.withValues(alpha: 0.15)),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Image.asset(icon, height: 22.h, width: 22.h),
            6.hBox,
            SizedBox(
              height: 22.h,
              child: FittedBox(
                child: TextWidget(
                  value,
                  isTranslate: false,
                  style: context.bodyMedium.size(15).w700.colorExt(color),
                ),
              ),
            ),
            2.hBox,
            TextWidget(
              label,
              textAlign: TextAlign.center,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style:
                  context.bodyMedium.size(10).colorExt(ColorManager.secondaryText),
            ),
          ],
        ),
      ),
    );
  }
}

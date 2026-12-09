import 'package:general/src/features/agency/agency_figure.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/agency_assets.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/agency_host_report/agency_host_report_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/monthly_data_item_widget.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/target_window_countdown_card.dart';

/// The host's own figures for the CURRENT target window (not the month): the
/// profit earned inside it, the gifts received inside it, the mic time inside
/// it, and how long is left before it closes.
///
/// Everything here follows `target_period`, including the heading, because a
/// daily target and a monthly one are indistinguishable otherwise — which is
/// exactly how "my daily target shows the whole month" was reported. The
/// per-day breakdown table underneath (`daly_reports`) deliberately stays
/// monthly.
///
/// Window fields are read with a fallback to the monthly ones so the screen
/// still renders against a server that hasn't shipped them yet.
class MonthlyData extends StatelessWidget {
  final AgencyHostReportState state;

  const MonthlyData({super.key, required this.state});

  /// The "what is this?" mark of the target earnings card.
  static const ValueKey<String> explainKey = ValueKey('monthly_data_explain');

  /// Mic time as the server writes it (`HH:MM:SS`, AgencyService::formatLiveHours); nothing yet is a plain zero in that form, never an empty card.
  static String _micTime(String? value) => (value == null || value.trim().isEmpty) ? '00:00:00' : value;

  /// The heading follows the window the figures are scored over. An unknown or
  /// missing period keeps the historical "Monthly Data" wording rather than
  /// printing a raw key like `fifteen_days`.
  static String _sectionTitle(String? period) => switch (period) {
        'daily' => AgencyStrings.dailyData,
        'weekly' => AgencyStrings.weeklyData,
        'fifteen_days' => AgencyStrings.fifteenDaysData,
        _ => AgencyStrings.mounthlyData,
      };

  @override
  Widget build(BuildContext context) {
    // Under the unit system there is no target window: the section is the
    // month's (owner, 2026-09-24). Its "target earnings" tile and countdown
    // go - the unit card already shows the dollars, and a unit never expires -
    // and gifts / mic time are read from the month's fields, never window_*.
    final isUnit = state.data?.isUnitSystem == true;

    return Padding(
      padding: context.paddingSymmetric(
        horizontal: 15,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TextWidget(
            (isUnit
                    ? AgencyStrings.mounthlyData
                    : _sectionTitle(state.data?.targetPeriod))
                .tr(),
            style: context.bodyMedium.bold,
          ),
          10.hBox,
          Column(
            children: [
              // the two cards of a row are one height whatever their titles (one may take two lines)
              IntrinsicHeight(
                child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  if (!isUnit) ...[
                  // What the host EARNED inside the current window — not the
                  // balance: that is the dollars card at the top of this page.
                  // The "what is this?" icon opens the explanation.
                  MonthlyDataItemWidget(
                    title: AgencyStrings.targetEarnings.tr(),
                    subIcon: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        GestureDetector(
                          behavior: HitTestBehavior.opaque,
                          onTap: () => _showDialog(context),
                          child: Padding(
                            padding: EdgeInsetsDirectional.only(start: AppSpace.xs.w),
                            // the picture is a black glyph: it takes the secondary ink of the panel, as the title does (black was 1.22:1 on the dark card)
                            child: Image.asset(
                              AgencyAssets.warning,
                              key: MonthlyData.explainKey,
                              height: AppSpace.lg.h,
                              width: AppSpace.lg.h,
                              color: ColorManager.secondaryText,
                            ),
                          ),
                        ),
                      ],
                    ),
                    // Khaled 11-21: the dollar sign before the figure, no space, one left-to-right piece ("$12.5" as the dollars card)
                    value:
                        '${AppBidi.lri}\$${AppNum.adaptive(state.data?.windowSalary ?? state.data?.userSalary?.salary ?? '0', maxFractionDigits: 2, floor: true)}${AppBidi.pdi}',
                    textColor: ColorManager.primary,
                    icon: AgencyAssets.moneyBag,
                    scale: 14,
                  ),
                  20.wBox,
                  ],
                  // The report's `diamonds` field is the SUM of received-gift diamonds
                  // for the range (giftNum x giftPrice) — i.e. the received-gifts
                  // value in diamonds. Labeled accordingly per the owner decision.
                  MonthlyDataItemWidget(
                    title: AgencyStrings.receivedGifts.tr(),
                    value: agencyFigure(isUnit
                        ? state.data?.diamonds ?? '0'
                        : state.data?.windowDiamonds ??
                            state.data?.diamonds ??
                            '0'),
                    textColor: ColorManager.role.tertiary,
                    icon: AgencyAssets.agencydiamond,
                  ),
                ],
                ),
              ),
              10.hBox,
              // The "Effect Days" tile was removed here — it duplicated the
              // per-day active-day column already shown in the daily table below.
              Row(
                children: [
                  MonthlyDataItemWidget(
                    title: AgencyStrings.onMicTime.tr(),
                    value: _micTime(isUnit ? state.data?.liveMinutes : state.data?.windowLiveMinutes ?? state.data?.liveMinutes),
                    textColor: AppRole.info,
                    icon: AgencyAssets.agencyclock,
                  ),
                  // Sits beside mic time so the pair reads as "time spent /
                  // time left". Absent on a server without `period_end`, and
                  // then mic time keeps the full width it has today.
                  if (!isUnit &&
                      TargetWindowCountdownCard.canShow(
                    state.data?.periodEnd,
                  )) ...[
                    20.wBox,
                    TargetWindowCountdownCard(
                      periodEnd: state.data!.periodEnd!,
                    ),
                  ],
                ],
              ),
            ],
          ),
        ],
      ),
    );
  }

  Future<dynamic> _showDialog(
    BuildContext context,
  ) {
    return AppDialog.open(
      context: context,
      builder: (_) => AppDialog.animated(
        title: AgencyStrings.targetEarnings.tr(),
        description: AgencyStrings.profitsDescription.tr(),
        isHideConfirm: true,
        isUpdateDialog: false,
        showCloseIcon: true,
      ),
    );
  }
}

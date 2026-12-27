part of 'package:general/src/features/agency/presentation/host_agency/view/component/agency_manager_screen/view/agency_manager_screen.dart';

class FirstTabManagerScreen extends StatefulWidget {
  const FirstTabManagerScreen({super.key});

  @override
  State<FirstTabManagerScreen> createState() => _FirstTabManagerScreenState();
}

class _FirstTabManagerScreenState extends State<FirstTabManagerScreen> {
  @override
  void initState() {
    _fetchHostReport();
    super.initState();
  }

  /// Fetches the host report every time this tab is opened — the bloc is a
  /// long-lived singleton ([di]), so `isLoaded` stays true forever once it
  /// loads once and would otherwise keep showing whatever agency's data was
  /// cached last (e.g. after leaving/joining an agency) until the process is
  /// killed and relaunched. `isFirsLoading` is only set when there is nothing
  /// usable on screen yet (never loaded, or loaded for a different agency),
  /// so the loading indicator doesn't reappear on every routine reopen.
  void _fetchHostReport() {
    final bloc = di<AgencyHostReportBloc>();
    final currentAgencyId = MyDataModel.getInstance().myAgencyModel?.id;
    final isStaleAgency =
        bloc.state.requestState.isLoaded &&
        bloc.state.loadedAgencyId != currentAgencyId;
    bloc.add(
      AgencyHostReportEvent(
        isFirsLoading: !bloc.state.requestState.isLoaded || isStaleAgency,
        mounth: '${DateTime.now().month}',
        year: '${DateTime.now().year}',
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: () async {
        di<AgencyHostReportBloc>().add(
          AgencyHostReportEvent(
            mounth: firstTabAgencyTimeFilter.value.split('/')[1],
            year: firstTabAgencyTimeFilter.value.split('/')[0],
          ),
        );
        di<FetchMoreInfoAgencyBloc>().add(
          FetchMoreInfoForMonthEvent(
            month: firstTabAgencyTimeFilter.value.split('/')[1],
            year: firstTabAgencyTimeFilter.value.split('/')[0],
            agencyId:
                (MyDataModel.getInstance().myAgencyModel?.id ?? 0).toString(),
            page:
                di<FetchMoreInfoAgencyBloc>().state.userTargetCurrentPage
                    .toString(),
          ),
        );
      },
      child: SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        child: BlocBuilder<AgencyHostReportBloc, AgencyHostReportState>(
          bloc: di<AgencyHostReportBloc>(),
          builder: (context, state) {
            return AppAsyncView(
              reqState: state.requestState,
              title: AgencyStrings.noAgencyDataNowTitle.tr(),
              subTitle: AgencyStrings.noAgencyDataNowSubTitle.tr(),
              onTap: () {
                di<AgencyHostReportBloc>().add(
                  AgencyHostReportEvent(
                    isFirsLoading: true,
                    mounth: '${DateTime.now().month}',
                    year: '${DateTime.now().year}',
                  ),
                );
              },
              child: Column(
                children: [
                  Padding(
                    padding: context.paddingSymmetric(horizontal: 15),
                    child: Row(
                      children: [
                        DateWidget(
                          isFirstNotifier: true,
                          selectedDate: (value) {
                            firstTabAgencyTimeFilter.value = value;
                            firstTabAgencyTimeFilter.notifyListeners();
                          },
                          onPressed: () {
                            di<AgencyHostReportBloc>().add(
                              AgencyHostReportEvent(
                                mounth:
                                    firstTabAgencyTimeFilter.value.split(
                                      '/',
                                    )[1],
                                year:
                                    firstTabAgencyTimeFilter.value.split(
                                      '/',
                                    )[0],
                              ),
                            );
                            Navigator.pop(context);
                          },
                          isNeedTitle: false,
                        ),
                      ],
                    ),
                  ),
                  10.hBox,
                  // the host's dollars live here, not in the wallet (owner, 2026-11-14); the owner of the agency has his in the agency wallet
                  const HostDollars(),
                  MonthlyData(state: state),
                  10.hBox,
                  HostCenterTargetCard(state: state),
                  // بطاقة «نسبة الإنجاز» اتشالت بقرار المالك: الرقم نفسه بقى
                  // ظاهر كنسبة على شريط تقدّم التارجت الجاي، فكانت تكرار.
                  10.hBox,
                  DailyData(
                    isAdmin:
                        (di<InformationAgencyBloc>().state.data?.userStates ??
                            0) ==
                        1,
                    state: state,
                  ),
                  _LeaveAgencySection(state: state),
                  20.hBox,
                ],
              ),
            );
          },
        ),
      ),
    );
  }
}

/// The host center's target card. Under the unit system there is no ladder to
/// climb, so the tier card (and its arrow to the roster) gives way to the unit
/// card. An older server never says `unit`, so it keeps the tier card exactly
/// as before.
class HostCenterTargetCard extends StatelessWidget {
  final AgencyHostReportState state;

  const HostCenterTargetCard({super.key, required this.state});

  @override
  Widget build(BuildContext context) {
    final data = state.data;
    if (data != null && data.isUnitSystem) {
      // the unit card is the targets add-on's; with it absent (or closed on the server) the tier card stays
      for (final entry in agencyHostTargetCardSlot.visible()) {
        final card = entry.builder(context, data);
        if (card != null) return card;
      }
    }
    return _AchievedTargetSection(state: state);
  }
}

/// "Achieved Target" — the highest target level the host has reached this month,
/// showing its public requirement figures (diamonds / dollars / hours / days /
/// moments / reels) sourced from the host-reports `current_target`. The header
/// arrow opens the full "Targets" roster ([AgencyRoutes.allTargets]). No
/// conversion rate or host share is ever shown (admin-only).
class _AchievedTargetSection extends StatelessWidget {
  final AgencyHostReportState state;

  const _AchievedTargetSection({required this.state});

  @override
  Widget build(BuildContext context) {
    final target = state.data?.currentTarget;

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
            GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTap: () => context.pushNamedRoute(AgencyRoutes.allTargets),
              child: Row(
                children: [
                  Image.asset(AgencyAssets.moneyBag, scale: 18),
                  8.wBox,
                  TextWidget(
                    AgencyStrings.achievedTarget.tr(),
                    style: context.bodyMedium.bold.colorExt(
                      ColorManager.textPrimary,
                    ),
                  ),
                  // Which window the figures below are scored over. The owner
                  // asked for it here because a daily target and a monthly one
                  // look identical on this card otherwise - and a daily figure
                  // that had been summing the whole month is exactly how the
                  // bug was reported. The server sends the raw key; the four
                  // labels already exist for the room target, so they are
                  // reused rather than translated a second time.
                  if (_periodLabel(state.data?.targetPeriod) != null) ...[
                    8.wBox,
                    Container(
                      padding: context.paddingSymmetric(
                        horizontal: 8,
                        vertical: 2,
                      ),
                      decoration: BoxDecoration(
                        color: ColorManager.secondaryText.withValues(alpha: 0.12),
                        borderRadius: 20.radius,
                      ),
                      child: TextWidget(
                        _periodLabel(state.data?.targetPeriod)!.tr(),
                        style: context.bodyMedium
                            .size(11)
                            .w600
                            .colorExt(ColorManager.secondaryText),
                      ),
                    ),
                  ],
                  if (target?.level != null) ...[
                    8.wBox,
                    Container(
                      padding: context.paddingSymmetric(
                        horizontal: 8,
                        vertical: 2,
                      ),
                      decoration: BoxDecoration(
                        color: ColorManager.primary.withValues(alpha: 0.12),
                        borderRadius: 20.radius,
                      ),
                      child: TextWidget(
                        '${AgencyStrings.theLevel.tr()} ${target?.level}',
                        style: context.bodyMedium
                            .size(11)
                            .w600
                            .colorExt(ColorManager.primary),
                      ),
                    ),
                  ],
                  const Spacer(),
                  ForwardChevron(size: 15.h, color: ColorManager.secondaryText),
                ],
              ),
            ),
            12.hBox,
            // No `current_target` means the host hasn't reached the first
            // tier this month yet — the grid would otherwise render every
            // figure as a literal 0 (diamonds/usd/hours/days/moment/reel),
            // which reads as "broken", not "not started". Swap it for the
            // same encouragement prompt shown once a tier IS locked, so the
            // achieved-target card never has a state with nothing useful to
            // show.
            if (target == null)
              _NextTargetPrompt(
                next: state.data?.nextTarget,
                achievedDiamonds: state.data?.achievedDiamonds ?? 0,
                title: AgencyStrings.noTargetAchievedYet.tr(),
                guidance: AgencyStrings.noTargetAchievedYetGuidance.tr(),
              )
            else ...[
              TargetStatsGrid(target: target),
              if (state.data?.isCurrentAchieved == true &&
                  state.data?.nextTarget != null) ...[
                12.hBox,
                _NextTargetPrompt(
                  next: state.data!.nextTarget!,
                  achievedDiamonds: state.data?.achievedDiamonds ?? 0,
                ),
              ],
            ],
          ],
        ),
      ),
    );
  }

  /// The four period keys the server can send, mapped to the labels the room
  /// target already ships. Anything else - including an older server that
  /// omits the field - returns null and the badge simply does not appear,
  /// rather than printing a raw key like `fifteen_days` at the user.
  static String? _periodLabel(String? period) => switch (period) {
        'daily' => AgencyStrings.daily,
        'weekly' => AgencyStrings.weekly,
        'fifteen_days' => AgencyStrings.roomTargetFifteenDays,
        'monthly' => AgencyStrings.monthly,
        _ => null,
      };
}

/// Shown under the achieved-target card once the current tier is locked
/// (100%), nudging the host toward the next tier: remaining diamonds + its
/// reward. Also reused — with [title]/[guidance] overridden — for a host who
/// hasn't reached the FIRST tier yet, where [next] is that first tier and
/// there is no [AgencyHostReportEntity.currentTarget] to show instead of the
/// stats grid. No conversion rate / host share (admin-only) in either case.
class _NextTargetPrompt extends StatelessWidget {
  final AgencyTargetEntity? next;
  final int achievedDiamonds;
  final String? title;
  final String? guidance;

  const _NextTargetPrompt({
    required this.next,
    required this.achievedDiamonds,
    this.title,
    this.guidance,
  });

  @override
  Widget build(BuildContext context) {
    final next = this.next;
    final nextDiamonds = AppNum.toInt64(next?.diamonds);
    final progress =
        nextDiamonds > 0
            ? (achievedDiamonds / nextDiamonds).clamp(0.0, 1.0)
            : 0.0;
    return Container(
      width: double.infinity,
      padding: context.paddingAll(12),
      decoration: BoxDecoration(
        color: ColorManager.primary.withValues(alpha: 0.06),
        borderRadius: 10.radius,
        border: Border.all(color: ColorManager.primary.withValues(alpha: 0.15)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(
                Icons.emoji_events_rounded,
                color: ColorManager.primary,
                size: 18.h,
              ),
              8.wBox,
              Expanded(
                child: TextWidget(
                  title ?? AgencyStrings.nextTargetEncourage.tr(),
                  style: context.bodyMedium
                      .size(12)
                      .w600
                      .colorExt(ColorManager.primary),
                ),
              ),
              if (next?.level != null) ...[
                8.wBox,
                Container(
                  padding: context.paddingSymmetric(horizontal: 8, vertical: 2),
                  decoration: BoxDecoration(
                    color: ColorManager.primary.withValues(alpha: 0.12),
                    borderRadius: 20.radius,
                  ),
                  child: TextWidget(
                    '${AgencyStrings.theLevel.tr()} ${next?.level}',
                    style: context.bodyMedium
                        .size(11)
                        .w600
                        .colorExt(ColorManager.primary),
                  ),
                ),
              ],
            ],
          ),
          if (guidance != null) ...[
            6.hBox,
            TextWidget(
              guidance!,
              style: context.bodyMedium
                  .size(12)
                  .colorExt(ColorManager.secondaryText),
            ),
          ],
          if (next != null) ...[
            10.hBox,
            Row(
              children: [
                PlaceWidget('wallet.coin_icon', args: {'kind': 'coinsVip', 'scale': 20}),
                8.wBox,
                TextWidget(
                  AppNum.adaptive(next.diamonds ?? '0'),
                  style: context.bodyMedium
                      .size(13)
                      .bold
                      .colorExt(ColorManager.textPrimary),
                ),
                if (next.dollarValue != null) ...[
                  8.wBox,
                  TextWidget(
                    '(${next.dollarValue}\$)',
                    style: context.bodyMedium
                        .size(12)
                        .colorExt(ColorManager.secondaryText),
                  ),
                ],
              ],
            ),
            8.hBox,
            TextWidget(
              '${AgencyStrings.remainingToNextTarget.tr()}: ${AppNum.adaptive(next.remainingDiamonds ?? 0)}',
              style: context.bodyMedium
                  .size(12)
                  .colorExt(ColorManager.textPrimary),
            ),
            10.hBox,
            Row(
              children: [
                Expanded(
                  child: ClipRRect(
                    borderRadius: 8.radius,
                    child: AppProgress.linear(value: progress),
                  ),
                ),
                8.wBox,
                TextWidget(
                  '${(progress * 100).toStringAsFixed(0)}%',
                  style: context.bodyMedium
                      .size(12)
                      .w600
                      .colorExt(ColorManager.primary),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// Leave-agency action, shown at the bottom of the host center. Only rendered
/// when the backend flags the host as eligible ([hostCanLeaveAgency]). When a
/// request is already pending it shows a status chip; when the leave window is
/// closed the button is disabled with the allowed day-range; otherwise a
/// confirmation dialog dispatches [LeaveAgencyEvent] through [LeaveAgencyBloc].
class _LeaveAgencySection extends StatelessWidget {
  final AgencyHostReportState state;

  const _LeaveAgencySection({required this.state});

  bool _hasPendingLeaveRequest(dynamic v) {
    if (v == null) return false;
    if (v is bool) return v;
    final s = v.toString().trim().toLowerCase();
    return s.isNotEmpty &&
        s != 'null' &&
        s != 'false' &&
        s != '0' &&
        s != '[]' &&
        s != '{}';
  }

  @override
  Widget build(BuildContext context) {
    final report = state.data;
    if (report?.hostCanLeaveAgency != true) return const SizedBox.shrink();

    if (_hasPendingLeaveRequest(report?.requestLeaveAgency)) {
      return Padding(
        padding: context.paddingSymmetric(horizontal: 15, vertical: 12),
        child: Container(
          width: double.infinity,
          padding: context.paddingSymmetric(horizontal: 12, vertical: 12),
          decoration: BoxDecoration(
            color: AppRole.info.withValues(alpha: 0.10),
            borderRadius: 10.radius,
            border: Border.all(
              color: AppRole.info.withValues(alpha: 0.3),
            ),
          ),
          child: Row(
            children: [
              Icon(
                Icons.hourglass_top_rounded,
                color: AppRole.info,
                size: 18.h,
              ),
              8.wBox,
              Expanded(
                child: TextWidget(
                  AgencyStrings.leaveRequestPending.tr(),
                  style: context.bodyMedium
                      .size(13)
                      .colorExt(ColorManager.textPrimary),
                ),
              ),
            ],
          ),
        ),
      );
    }

    final window = report?.leaveWindow;
    final bool isOpen = window?.open ?? true;

    return BlocListener<LeaveAgencyBloc, LeaveAgencyState>(
      bloc: di<LeaveAgencyBloc>(),
      listener: (context, lState) {
        if (lState.state.isLoading) {
          AppToast.show(context, '', tone: AppToastTone.success, loading: true);
        } else if (lState.state.isLoaded) {
          // The bloc pops the confirmation dialog on success; its own success
          // toast targets that now-unmounted dialog context and is skipped, so
          // surface it here from the still-mounted screen context and refresh
          // the report so the button flips to the "pending" state.
          AppToast.success(context, lState.message ?? '');
          di<AgencyHostReportBloc>().add(
            AgencyHostReportEvent(
              mounth: firstTabAgencyTimeFilter.value.split('/')[1],
              year: firstTabAgencyTimeFilter.value.split('/')[0],
            ),
          );
        }
      },
      child: Padding(
        padding: context.paddingSymmetric(horizontal: 15, vertical: 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AppButton.styled(
              title: AgencyStrings.leaveAgency.tr(),
              backgroundColor:
                  isOpen
                      ? AppRole.danger
                      : AppRole.textSecondary.withValues(alpha: 0.4),
              titleColor: AppRole.onDark,
              fontWeight: FontWeight.w600,
              onPressed: isOpen ? () => _confirmLeave(context) : null,
            ),
            if (!isOpen) ...[
              8.hBox,
              TextWidget(
                AgencyStrings.leaveWindowClosed.tr(
                  namedArgs: {
                    'from': '${window?.from ?? '-'}',
                    'to': '${window?.to ?? '-'}',
                  },
                ),
                textAlign: TextAlign.center,
                style: context.bodyMedium
                    .size(11)
                    .colorExt(ColorManager.secondaryText),
              ),
            ],
          ],
        ),
      ),
    );
  }

  void _confirmLeave(BuildContext context) {
    AppDialog.open(
      context: context,
      builder:
          (dialogContext) => AppDialog.animated(
            title: AgencyStrings.leaveAgency.tr(),
            description: AgencyStrings.leaveAgencyConfirm.tr(),
            conText: StringManager.confirm.tr(),
            cancelText: StringManager.cancel.tr(),
            onTap: () {
              di<LeaveAgencyBloc>().add(
                LeaveAgencyEvent(context: dialogContext),
              );
            },
          ),
    );
  }
}

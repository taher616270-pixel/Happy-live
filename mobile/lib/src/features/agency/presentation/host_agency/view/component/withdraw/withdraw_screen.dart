import 'package:general/src/features/agency/agency_withdrawal_door.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/features/agency/domain/my_agency.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/agency_assets.dart';
import 'package:general/src/components/agency_kit/user_type_switcher.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/domain/entity/agency_wallet_log_entity.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/agency_wallet_log/agency_wallet_log_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/search_manager/search_user_agency_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/withdraw/agency_wallet_log_screen.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_event.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/withdraw/dollars_view.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/withdraw/wallet_shared_widgets.dart';

class WithdrawScreen extends StatefulWidget {
  const WithdrawScreen({super.key, this.isMySalary = true});

  final bool isMySalary;

  static const ValueKey<String> warningKey = ValueKey('agency_wallet_warning');
  static const ValueKey<String> recordKey = ValueKey('agency_wallet_record');

  @override
  State<WithdrawScreen> createState() => _WithdrawScreenState();
}

class _WithdrawScreenState extends State<WithdrawScreen> {
  late final TextEditingController userIdController,
      agencyIdController,
      amountController;
  ValueNotifier<int> userType = ValueNotifier<int>(0);

  final AgencyWalletLogBloc _agencyWalletLogBloc = di<AgencyWalletLogBloc>();

  /// Two entirely separate wallets (owner decision): the agency's own wallet
  /// and the host's personal wallet never mix on this screen. This is the
  /// ONLY entry point into [WithdrawScreen] in the app today (the agency
  /// wallet icon in the agency-manager header), and it must always resolve to
  /// the agency branch below — `isMySalary` defaults to true only so a future
  /// personal-wallet entry point stays safe if it forgets to pass it.
  bool get _isAgencyContext => !widget.isMySalary;

  /// The current agency's display name, for the "Agency Wallet" subtitle.
  String? get _agencyName => MyDataModel.getInstance().myAgencyModel?.name;

  @override
  void initState() {
    userIdController = TextEditingController();
    agencyIdController = TextEditingController();
    amountController = TextEditingController();
    if (PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot').value?['loaded'] != true) {
      Places.call('wallet.balance', {'op': 'refresh'});
    }
    if (_isAgencyContext &&
        _agencyWalletLogBloc.state.requestState != RequestState.loaded) {
      _agencyWalletLogBloc.add(const GetAgencyWalletLogEvent(isFirstLoading: true));
    }
    if (!_isAgencyContext) {
      // Financial gate for the (currently unreachable) personal-salary
      // branch — kept fresh unconditionally since AgencyHostReportBloc is a
      // long-lived singleton that never re-fetches on its own.
      final reportBloc = di<AgencyHostReportBloc>();
      final currentAgencyId = MyDataModel.getInstance().myAgencyModel?.id;
      final isStaleAgencyReport = reportBloc.state.requestState.isLoaded &&
          reportBloc.state.loadedAgencyId != currentAgencyId;
      reportBloc.add(
        AgencyHostReportEvent(
          isFirsLoading:
              !reportBloc.state.requestState.isLoaded || isStaleAgencyReport,
          mounth: '${DateTime.now().month}',
          year: '${DateTime.now().year}',
        ),
      );
    }
    super.initState();
  }

  @override
  void dispose() {
    userIdController.dispose();
    agencyIdController.dispose();
    amountController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return _isAgencyContext ? _buildAgencyWallet(context) : _buildPersonalSalary(context);
  }

  // ---------------------------------------------------------------------
  // Agency wallet — same page as the personal profits wallet (DollarsView):
  // same balance/send/withdraw/record components, only the data source
  // differs (owner decision 2026-08-31).
  // ---------------------------------------------------------------------

  void _openWithdraw() => AgencyWithdrawalDoor.go(context, kind: AgencyWithdrawalDoor.agencyKind, label: AgencyStrings.withdrawingTheAgencySalary.tr());

  void _openWalletLog() {
    Navigator.push(
      context,
      MaterialPageRoute(builder: (_) => const AgencyWalletLogScreen()),
    );
  }

  void _readAgencyAgain() => di<InformationAgencyBloc>().add(InformationAgencyEvent(month: '${DateTime.now().month}', year: '${DateTime.now().year}'));

  /// The agency's own balance, which every send of this wallet is checked against (owner 11-21: each wallet is its own balance). Null while
  /// it has not come: no dialog opens then (the amount dialog would fall back to his personal dollars), he is told to wait, or that it
  /// failed, and it is asked again.
  double? _agencyBalanceOrAskAgain() {
    final info = di<InformationAgencyBloc>().state;
    final balance = info.data?.walletBalance;
    if (balance != null) return balance;
    if (info.requestState.isLoading) {
      AppToast.show(context, '', tone: AppToastTone.success, loading: true);
      return null;
    }
    AppToast.error(context, StringManager.couldNotLoad.tr());
    _readAgencyAgain();
    return null;
  }

  /// Same send flow as the personal wallet ([DollarsView._showSendOptions]): to himself (owner 11-21), to a user, to a shipping agency, every
  /// one cut from the agency's own wallet and checked against its balance only.
  void _showAgencySendOptions() {
    final balance = _agencyBalanceOrAskAgain();
    if (balance == null) return;
    di<ChargeRatesBloc>().add(const GetChargeRatesEvent());
    showWalletSheet(
      context: context,
      builder: (sheetContext) => SendOptionsSheet(
        onSendToMyself: () {
          Navigator.pop(sheetContext);
          _openAgencySelfTransferDialog(balance);
        },
        onSendToUser: () {
          Navigator.pop(sheetContext);
          _openAgencyTransferSheet(1, balance);
        },
        onSendToShippingAgent: () {
          Navigator.pop(sheetContext);
          _openAgencyTransferSheet(0, balance);
        },
      ),
    );
  }

  /// To the agency's owner himself, from the agency's wallet: the same call as a send to a user (`charge_dollar_for_owner`, type user), with
  /// his own id; the server prices it SELF and cuts the agency wallet only.
  void _openAgencySelfTransferDialog(double agencyBalance) {
    showSelfTransferDialog(
      context,
      balanceOverride: agencyBalance,
      send: (userId, usd) => _chargeFromAgency(context, id: userId, type: 'user', usd: usd),
    );
  }

  void _chargeFromAgency(BuildContext context, {required String id, required String type, required String usd}) {
    if (di<ChargeDollarsForUserBloc>().state.requestState.isLoading) return;
    di<ChargeDollarsForUserBloc>().add(ChargeDollarsForUserEvent(context: context, id: id, type: type, amount: usd));
  }

  void _openAgencyTransferSheet(int type, double agencyBalance) {
    showWalletSheet(
      context: context,
      builder: (_) => SendTransferSheet(
        type: type,
        balanceOverride: agencyBalance,
        // Debits the agency's OWN wallet (`ChargeDollarForOwner` ->
        // AgencyWalletHelper), never the host's personal one — the same
        // endpoint this screen already used before this UI rewrite.
        sendCharge: (sheetContext, {required targetId, required type, required usd}) =>
            _chargeFromAgency(sheetContext, id: targetId, type: type, usd: usd),
      ),
    );
  }

  Widget _buildAgencyBalanceCard(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: context.paddingAll(16),
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: 14.radius,
        border: Border.all(color: ColorManager.cardBorderColor),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Image.asset(AgencyAssets.dollar1, height: 34.h),
          12.wBox,
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextWidget(
                  AgencyStrings.availableBalance.tr(),
                  style: context.bodySmall.colorExt(ColorManager.secondaryText),
                ),
                4.hBox,
                BlocBuilder<InformationAgencyBloc, InformationAgencyState>(
                  bloc: di<InformationAgencyBloc>(),
                  buildWhen: (prev, curr) =>
                      prev.data?.walletBalance != curr.data?.walletBalance,
                  builder: (context, infoState) {
                    final walletBalance = infoState.data?.walletBalance;
                    return TextWidget(
                      walletBalance != null
                          ? walletUsdText(walletBalance)
                          : '—',
                      isTranslate: false,
                      style: context.bodyMedium
                          .size(24)
                          .w700
                          .colorExt(ColorManager.textPrimary),
                    );
                  },
                ),
              ],
            ),
          ),
          // the kit's quiet pill, as the host's dollars card has its Record (Khaled 11-21: one Record in the two wallets)
          AppPillAction(key: WithdrawScreen.recordKey, label: AgencyStrings.record.tr(), done: true, onTap: _openWalletLog),
        ],
      ),
    );
  }

  /// The warning's wash: the theme's warning at 16% over the surface, as the kit's warning chips are painted (white on the orange read 2.3:1,
  /// Khaled 11-21).
  static Color warningFill() => Color.alphaBlend(AppRole.warning.withValues(alpha: 0.16), AppRole.surface);

  /// The warning's own ink where it reads 4.5:1 on [warningFill], moved toward the text ink as far as it must.
  static Color warningInk() => ColorManager.inkOnOwnWash(AppRole.warning, AppRole.textPrimary, over: [AppRole.surface]);

  Widget _buildAgencyWarning(BuildContext context) {
    final ink = warningInk();
    return Container(
      key: WithdrawScreen.warningKey,
      width: double.infinity,
      padding: context.paddingSymmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: warningFill(),
        borderRadius: 10.radius,
        border: Border.all(color: AppRole.warning.withValues(alpha: 0.35)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(Icons.warning_amber_rounded, color: ink, size: 20.h),
          8.wBox,
          Expanded(
            child: TextWidget(
              AgencyStrings.agencyWalletWarning.tr(),
              style: context.bodyMedium.size(13).w700.colorExt(ink),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildAgencyWallet(BuildContext context) {
    return AppScaffold(
      // the page's top bar (the theme's header, owner 11-24: no colour of its own); its two lines take the bar's ink
      appBar: AppBarWidget(title: _AgencyWalletTitle(agencyName: _agencyName)),
      body: BlocListener<ChargeDollarsForUserBloc, ChargeDollarsForUserState>(
        bloc: di<ChargeDollarsForUserBloc>(),
        listener: (context, state) {
          if (state.requestState.isLoading) {
            AppToast.show(context, '', tone: AppToastTone.success, loading: true);
          } else if (state.requestState.isLoaded) {
            AppToast.success(context, AgencyStrings.transferSuccess.tr());
            _readAgencyAgain();
            _agencyWalletLogBloc.add(const GetAgencyWalletLogEvent(isRefresh: true));
            // Back on this screen with the refreshed balance and record: the "Send" sheet a send to a user or an agency leaves open is
            // closed; a send to himself has no sheet open (the confirm and amount dialogs were popped before the transfer was fired), and
            // this screen stays.
            final page = ModalRoute.of(context);
            Navigator.of(context).popUntil((route) => route == page || route.isFirst);
          }
        },
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: context.paddingAll(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  _buildAgencyWarning(context),
                  16.hBox,
                  _buildAgencyBalanceCard(context),
                  20.hBox,
                  Row(
                    children: [
                      Expanded(
                        child: WalletActionButton(
                          icon: AgencyAssets.sendIcon,
                          label: StringManager.send.tr(),
                          filled: true,
                          onTap: _showAgencySendOptions,
                        ),
                      ),
                      if (AgencyWithdrawalDoor.open) ...[
                        12.wBox,
                        Expanded(
                          child: WalletActionButton(
                            icon: AgencyAssets.agencyWallet,
                            label: AgencyStrings.withdraw.tr(),
                            filled: false,
                            onTap: _openWithdraw,
                          ),
                        ),
                      ],
                    ],
                  ),
                  20.hBox,
                  TextWidget(
                    AgencyStrings.walletRecord.tr(),
                    style: context.bodyMedium.w600
                        .size(15)
                        .colorExt(ColorManager.secondaryText),
                  ),
                ],
              ),
            ),
            Expanded(
              child: BlocBuilder<AgencyWalletLogBloc, AgencyWalletLogState>(
                bloc: _agencyWalletLogBloc,
                builder: (context, state) {
                  return PaginatedListSection<AgencyWalletLogEntity>(
                    requestState: state.requestState,
                    data: state.data,
                    isPaginating: state.isPaginating,
                    maxItems: 5,
                    onRetry: () => _agencyWalletLogBloc
                        .add(const GetAgencyWalletLogEvent(isFirstLoading: true)),
                    onRefresh: () async => _agencyWalletLogBloc
                        .add(const GetAgencyWalletLogEvent(isRefresh: true)),
                    itemBuilder: (item) {
                      final String? host = item.host;
                      final bool hasHost = host != null && host.isNotEmpty;
                      return LedgerRow(
                        title: item.title ?? '',
                        amount: (item.amount ?? 0).abs(),
                        isCredit: item.isCredit,
                        createdAt: item.createdAt,
                        subtitleParts: hasHost
                            ? [
                                AgencyStrings.agencyWalletLogHost
                                    .tr(namedArgs: {'host': host}),
                                item.counterpart ?? '',
                              ]
                            : const [],
                      );
                    },
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }

  // ---------------------------------------------------------------------
  // Personal salary withdraw — unreachable today (see [_isAgencyContext]
  // doc), kept unchanged so a future personal-wallet entry point stays safe.
  // ---------------------------------------------------------------------

  bool _passesWithdrawGates(BuildContext context) {
    final report = di<AgencyHostReportBloc>().state.data;
    final window = report?.withdrawWindow;
    if (window != null && window.open == false) {
      AppToast.success(context, AgencyStrings.withdrawWindowClosed.tr(
          namedArgs: {'from': '${window.from ?? '-'}', 'to': '${window.to ?? '-'}'},
        ));
      return false;
    }
    final min = report?.minWithdrawShipping;
    if (userType.value != 1 && min != null && min > 0) {
      final amount = double.tryParse(amountController.text.trim()) ?? 0;
      if (amount < min) {
        AppToast.success(context, AgencyStrings.amountBelowMinWithdraw.tr(namedArgs: {'min': '$min'}));
        return false;
      }
    }
    return true;
  }

  Widget _buildPersonalSalary(BuildContext context) {
    return AppScaffold(
      extendBodyBehindAppBar: true,
      title: AgencyStrings.withdrawMySalary.tr(),
      body: BlocListener<ChargeDollarsForUserBloc, ChargeDollarsForUserState>(
        bloc: di<ChargeDollarsForUserBloc>(),
        listener: (context, state) {
          if (state.requestState.isLoading) {
            AppToast.show(context, '', tone: AppToastTone.success, loading: true);
          } else if (state.requestState.isLoaded) {
            AppToast.success(context, AgencyStrings.transferSuccess.tr());
            Places.call('wallet.balance', {'op': 'refresh'});
            Navigator.pop(context);
          }
        },
        child: SingleChildScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          child: Container(
            color: ColorManager.scaffoldBgAlt,
            padding: context.paddingSymmetric(horizontal: 20),
            height: ScreenUtil().screenHeight,
            width: ScreenUtil().screenWidth,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                150.hBox,
                Align(
                  alignment: AlignmentDirectional.center,
                  child: Container(
                    width: ScreenUtil().screenWidth,
                    margin: context.paddingSymmetric(horizontal: 10, vertical: 30),
                    padding: context.paddingSymmetric(vertical: 10),
                    decoration: const BoxDecoration(color: ColorManager.transparent),
                    child: Column(
                      children: [
                        ValueListenableBuilder<Map<String, Object?>?>(
                          valueListenable: PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot'),
                          builder: (context, balance, _) {
                            return TextWidget(
                              AppNum.adaptive(
                                (balance?['agentUsd'] as double?) ?? 0.0,
                                maxFractionDigits: 2,
                                floor: true,
                              ),
                              style: context.bodyMedium
                                  .size(30)
                                  .w700
                                  .colorExt(ColorManager.textPrimary),
                            );
                          },
                        ),
                        TextWidget(
                          AgencyStrings.availableBalance.tr(),
                          style: context.bodyMedium
                              .size(14)
                              .w700
                              .colorExt(ColorManager.textPrimary),
                        ),
                      ],
                    ),
                  ),
                ),
                30.hBox,
                TextWidget(
                  AgencyStrings.userType_,
                  style: TextStyle(fontSize: 15.sp, color: ColorManager.textPrimary),
                ),
                5.hBox,
                UserTypeSwitcherWidget(userType: userType, firstLabel: AgencyStrings.shippingAgents),
                15.hBox,
                Expanded(
                  child: UserTypeContentWidget(
                    userType: userType,
                    agencyIdController: agencyIdController,
                    userIdController: userIdController,
                    amountController: amountController,
                    isDollarsValue: true,
                    onPressedTransfer: () {
                      if (!_passesWithdrawGates(context)) return;
                      if (!di<ChargeDollarsForUserBloc>().state.requestState.isLoading) {
                        di<ChargeDollarsForUserBloc>().add(
                          ChargeDollarsForUserEvent(
                            id: di<SearchUserAgencyBloc>().state.param?.id ?? '-1',
                            type: userType.value == 1 ? "user" : "agency",
                            amount: amountController.text,
                            context: context,
                          ),
                        );
                      }
                    },
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// The agency wallet's title: what the page is and, under it, the agency's name, both in the ink of the bar they sit on (the theme's header).
class _AgencyWalletTitle extends StatelessWidget {
  const _AgencyWalletTitle({required this.agencyName});

  final String? agencyName;

  @override
  Widget build(BuildContext context) {
    final ink = IconTheme.of(context).color ?? AppRole.onBar;
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        TextWidget(
          AgencyStrings.withdrawingTheAgencySalary.tr(),
          style: context.bodyMedium.size(18).w600.colorExt(ink),
        ),
        if (agencyName != null && agencyName!.isNotEmpty)
          TextWidget(
            agencyName!,
            isTranslate: false,
            overflow: TextOverflow.ellipsis,
            style: context.bodySmall.colorExt(ink.withValues(alpha: 0.85)),
          ),
      ],
    );
  }
}

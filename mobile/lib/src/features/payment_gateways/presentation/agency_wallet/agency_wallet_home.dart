import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_api.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_models.dart';
import 'package:general/src/features/payment_gateways/charge_agency_assets.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_strings.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/history_screen.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/topup_screens.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/transfer_screen.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/withdraw_screens.dart';

/// The home of the charging agency as a wallet (owner 2026-11-18): who the agency is (with the pencil that opens its data), the balance card with the top-up button
/// inside it, two actions (transfer, withdraw), and the figures of a period. The history is the icon of the bar. Every figure is the server's text; the balance is the
/// agency's own. A frozen agency can do none of the three (the server stops them too).
class AgencyWalletHome extends StatefulWidget {
  const AgencyWalletHome({
    super.key,
    required this.gateway,
    required this.uploader,
    required this.name,
    required this.image,
    required this.agencyId,
    required this.balance,
    required this.frozen,
    required this.onEditData,
    this.frozenMessage,
    this.onRefresh,
    this.pickReceipt = pickReceiptFromGallery,
  });

  final AgencyWalletGateway gateway;
  final ReceiptUploader uploader;
  final String name;
  final String image;
  final int agencyId;

  /// The coins of the agency, as text (up to 9e15).
  final Object? balance;
  final bool frozen;
  final String? frozenMessage;
  final VoidCallback onEditData;
  final Future<void> Function()? onRefresh;
  final ReceiptPicker pickReceipt;

  @override
  State<AgencyWalletHome> createState() => _AgencyWalletHomeState();
}

class _AgencyWalletHomeState extends State<AgencyWalletHome> {
  bool _hidden = false;
  StatsPeriod _period = StatsPeriod.week;
  late Future<AgencyStats> _stats = widget.gateway.stats(_period);

  bool get _zero => (AppNum.toInt64OrNull(widget.balance) ?? 0) <= 0;

  void _push(Widget screen) => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => screen)).then((_) {
        if (mounted) _reload();
      });

  Future<void> _reload() async {
    setState(() {
      _stats = widget.gateway.stats(_period);
    });
    await widget.onRefresh?.call();
  }

  void _topup() => _push(TopupMethodsScreen(gateway: widget.gateway, uploader: widget.uploader, pickReceipt: widget.pickReceipt));

  Future<void> _transfer() async {
    if (_zero) {
      await showAppBottomSheet<void>(
        context,
        title: AgencyWalletStrings.zeroBalanceTitle.tr(),
        child: Builder(
          builder: (sheet) => Padding(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Text(AgencyWalletStrings.zeroBalanceMessage.tr(), style: AppText.body(sheet, color: AppRole.textSecondary)),
            SizedBox(height: AppSpace.lg.h),
            AppButton(
              key: const ValueKey('zero_topup'),
              label: AgencyWalletStrings.topupTitle.tr(),
              onPressed: () {
                Navigator.of(sheet).pop();
                _topup();
              },
            ),
          ]),
        ),
        ),
      );
      return;
    }
    _push(TransferScreen(gateway: widget.gateway));
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyWalletStrings.agencyTitle.tr(),
      actions: [
        AppIconButton(
          icon: Icons.history_rounded,
          semanticLabel: AgencyWalletStrings.historyTitle.tr(),
          onPressed: () => _push(AgencyHistoryScreen(gateway: widget.gateway)),
        ),
      ],
      body: RefreshIndicator(
        onRefresh: _reload,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.all(AppSpace.lg.w),
          children: [
            if (widget.frozen) ...[
              Builder(builder: (context) {
                final (Color fill, Color ink) = const AppMiniLabel(label: '', tone: AppMiniLabelTone.warning).colors;
                return Container(
                  key: const ValueKey('wallet_frozen'),
                  padding: EdgeInsets.all(AppSpace.md.w),
                  decoration: BoxDecoration(color: fill, borderRadius: BorderRadius.circular(AppRadius.md.r)),
                  child: Row(children: [
                    Icon(Icons.ac_unit_rounded, color: ink, size: 22.w),
                    SizedBox(width: AppSpace.md.w),
                    Expanded(child: Text((widget.frozenMessage?.isNotEmpty ?? false) ? widget.frozenMessage! : AgencyWalletStrings.frozenBanner.tr(), style: AppText.body(context, color: ink))),
                  ]),
                );
              }),
              SizedBox(height: AppSpace.md.h),
            ],
            _identity(context),
            SizedBox(height: AppSpace.md.h),
            _balanceCard(context),
            SizedBox(height: AppSpace.md.h),
            Row(children: [
              Expanded(child: AppActionTile(key: const ValueKey('wallet_transfer'), icon: Icons.swap_horiz_rounded, label: AgencyWalletStrings.actionTransfer.tr(), onTap: widget.frozen ? null : _transfer)),
              SizedBox(width: AppSpace.md.w),
              Expanded(
                child: AppActionTile(
                  key: const ValueKey('wallet_withdraw'),
                  icon: Icons.arrow_circle_up_outlined,
                  label: AgencyWalletStrings.actionWithdraw.tr(),
                  onTap: widget.frozen ? null : () => _push(WithdrawScreen(gateway: widget.gateway)),
                ),
              ),
            ]),
            SizedBox(height: AppSpace.xl.h),
            _statsSection(context),
          ],
        ),
      ),
    );
  }

  Widget _identity(BuildContext context) {
    return Row(children: [
      EntityImage(image: widget.image, size: 52.w, name: widget.name),
      SizedBox(width: AppSpace.md.w),
      Expanded(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(widget.name, style: AppText.title(context), maxLines: 1, overflow: TextOverflow.ellipsis),
          SizedBox(height: AppSpace.xs.h),
          Row(children: [
            Flexible(
              child: PublicIdView(
                value: '${widget.agencyId}',
                copyable: true,
                mainAxisAlignment: MainAxisAlignment.start,
                plainColor: AppRole.textSecondary,
                textStyle: context.bodyMedium,
              ),
            ),
            SizedBox(width: AppSpace.sm.w),
            AppMiniLabel(label: (widget.frozen ? AgencyWalletStrings.statusFrozen : AgencyWalletStrings.statusActive).tr(), tone: widget.frozen ? AppMiniLabelTone.warning : AppMiniLabelTone.accent),
          ]),
        ]),
      ),
      AppIconButton(key: const ValueKey('wallet_edit'), icon: Icons.edit_outlined, semanticLabel: AgencyWalletStrings.editAgencyData.tr(), onPressed: widget.onEditData),
    ]);
  }

  Widget _balanceCard(BuildContext context) {
    return FutureBuilder<AgencyStats>(
      future: _stats,
      builder: (context, snap) {
        final pending = snap.data?.pendingTopups;
        Widget? strip;
        if (pending != null && pending.count > 0) {
          strip = AppBalanceStrip(
            key: const ValueKey('wallet_pending_strip'),
            label: appPlural(AgencyWalletStrings.topupRequestsCount.tr(), pending.count),
            onTap: () => _push(TopupRequestsScreen(gateway: widget.gateway, uploader: widget.uploader, pickReceipt: widget.pickReceipt)),
          );
        } else if (_zero) {
          strip = AppBalanceStrip(key: const ValueKey('wallet_zero_strip'), label: AgencyWalletStrings.zeroBalanceStrip.tr());
        }
        return AppBalanceCard(
          key: const ValueKey('wallet_balance'),
          title: AgencyWalletStrings.agencyBalance.tr(),
          value: widget.balance,
          hidden: _hidden,
          onToggleHidden: () => setState(() => _hidden = !_hidden),
          toggleLabel: AgencyWalletStrings.hideBalance.tr(),
          unit: PlaceWidget('wallet.coin_icon', args: {'size': 34.h, 'fallbackAsset': ChargeAgencyAssets.coin}),
          action: AppBalanceAction(key: const ValueKey('wallet_topup'), label: AgencyWalletStrings.topupTitle.tr(), onTap: widget.frozen ? null : _topup),
          strip: strip,
        );
      },
    );
  }

  Widget _statsSection(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(AgencyWalletStrings.statsTitle.tr(), style: AppText.title(context)),
      SizedBox(height: AppSpace.sm.h),
      AppSegmented<StatsPeriod>(
        key: const ValueKey('wallet_period'),
        segments: [
          AppSegment(value: StatsPeriod.day, label: AgencyWalletStrings.periodDay.tr()),
          AppSegment(value: StatsPeriod.week, label: AgencyWalletStrings.periodWeek.tr()),
          AppSegment(value: StatsPeriod.month, label: AgencyWalletStrings.periodMonth.tr()),
        ],
        selected: _period,
        onChanged: (p) => setState(() {
          _period = p;
          _stats = widget.gateway.stats(p);
        }),
      ),
      SizedBox(height: AppSpace.md.h),
      FutureBuilder<AgencyStats>(
        future: _stats,
        builder: (context, snap) {
          if (snap.connectionState != ConnectionState.done) {
            return Column(children: [const AppSkeleton(height: 96, radius: AppRadius.md), SizedBox(height: AppSpace.md.h), const AppSkeleton(height: 96, radius: AppRadius.md)]);
          }
          if (snap.hasError) {
            return AppErrorView(message: AgencyWalletStrings.loadFailed.tr(), onRetry: () => setState(() => _stats = widget.gateway.stats(_period)));
          }
          final s = snap.data!;
          final Widget coin = PlaceWidget('wallet.coin_icon', args: {'size': 20.h, 'fallbackAsset': ChargeAgencyAssets.coin});
          return Column(children: [
            AppStatTile(
              key: const ValueKey('wallet_stat_transferred'),
              label: AgencyWalletStrings.statTransferred.tr(),
              value: s.transfers.coins,
              unit: coin,
              delta: appPlural(AgencyWalletStrings.transfersCount.tr(), s.transfers.count),
              child: s.series.isEmpty ? null : AppBarChart(key: const ValueKey('wallet_chart'), values: s.series),
            ),
            SizedBox(height: AppSpace.md.h),
            AppStatTilePair(
              first: AppStatTile(key: const ValueKey('wallet_stat_in'), label: AgencyWalletStrings.statTopupsIn.tr(), value: s.topupsIn.coins, unit: coin),
              second: AppStatTile(key: const ValueKey('wallet_stat_out'), label: AgencyWalletStrings.statWithdrawn.tr(), value: s.withdrawn, unit: coin),
            ),
            SizedBox(height: AppSpace.md.h),
            AppStatTile(
              key: const ValueKey('wallet_stat_pending'),
              label: AgencyWalletStrings.statPending.tr(),
              value: s.pendingTopups.count + s.pendingWithdrawals.count,
              delta: AgencyWalletStrings.statPendingDetail.tr(namedArgs: {'topups': '${s.pendingTopups.count}', 'withdrawals': '${s.pendingWithdrawals.count}'}),
              onTap: () => _push(TopupRequestsScreen(gateway: widget.gateway, uploader: widget.uploader, pickReceipt: widget.pickReceipt)),
            ),
          ]);
        },
      ),
    ]);
  }
}

import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_api.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_models.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_format.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_strings.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_widgets.dart';

/// All the movements of the agency in one list (top-ups, transfers, withdrawals), newest first, with the filters of the kind and of the state. The merge, the
/// filters and the order are the server's (`agencies/activity`); a page ends with a cursor and the next page is asked with it. A filter starts the list again.
class AgencyHistoryScreen extends StatefulWidget {
  const AgencyHistoryScreen({super.key, required this.gateway});

  final AgencyWalletGateway gateway;

  @override
  State<AgencyHistoryScreen> createState() => _AgencyHistoryScreenState();
}

class _AgencyHistoryScreenState extends State<AgencyHistoryScreen> {
  String _type = 'all';
  String _status = 'all';
  List<ActivityItem> _items = const [];
  String? _next;
  bool _loading = true;
  bool _loadingMore = false;
  bool _failed = false;
  int _generation = 0;
  final ScrollController _scroll = ScrollController();

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_scroll.hasClients && _scroll.position.extentAfter < 200 && _next != null && !_loadingMore && !_loading) _more();
    });
    _first();
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _first() async {
    final mine = ++_generation;
    setState(() {
      _loading = true;
      _failed = false;
      _items = const [];
      _next = null;
    });
    try {
      final page = await widget.gateway.activity(type: _type, status: _status);
      if (!mounted || mine != _generation) return;
      setState(() {
        _items = page.items;
        _next = page.next;
        _loading = false;
      });
    } catch (_) {
      if (!mounted || mine != _generation) return;
      setState(() {
        _loading = false;
        _failed = true;
      });
    }
  }

  Future<void> _more() async {
    final cursor = _next;
    if (cursor == null) return;
    final mine = _generation;
    setState(() => _loadingMore = true);
    try {
      final page = await widget.gateway.activity(type: _type, status: _status, cursor: cursor);
      if (!mounted || mine != _generation) return;
      setState(() {
        _items = [..._items, ...page.items];
        _next = page.next;
        _loadingMore = false;
      });
    } catch (_) {
      if (!mounted || mine != _generation) return;
      setState(() => _loadingMore = false);
    }
  }

  void _filter({String? type, String? status}) {
    _type = type ?? _type;
    _status = status ?? _status;
    _first();
  }

  AppTransactionRow _row(ActivityItem i) {
    final String title = switch (i.kind) {
      ActivityKind.topup => AgencyWalletStrings.movementTopup.tr(),
      ActivityKind.transfer => AgencyWalletStrings.movementTransferTo.tr(namedArgs: {'name': i.counterpartyName}),
      ActivityKind.withdraw => AgencyWalletStrings.movementWithdraw.tr(),
    };
    final bool credit = i.kind == ActivityKind.topup;
    return AppTransactionRow(
      key: ValueKey('movement_${i.kind.name}_${i.id}'),
      title: title,
      subtitle: [i.counterpartyName.isEmpty ? null : i.counterpartyName, whenText(context, i.at)].whereType<String>().join(' · '),
      amount: i.coins,
      image: i.counterpartyImage,
      person: !i.square,
      sign: credit ? '+' : '-',
      gain: credit && i.status == RequestStatus.approved,
      struck: i.status == RequestStatus.rejected,
      chip: i.status == RequestStatus.pending || i.status == RequestStatus.rejected ? RequestStatusChip(i.status) : null,
    );
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyWalletStrings.historyTitle.tr(),
      body: Column(
        children: [
          Padding(
            padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.md.h, AppSpace.lg.w, AppSpace.sm.h),
            child: AppSegmented<String>(
              key: const ValueKey('history_type'),
              segments: [
                AppSegment(value: 'all', label: AgencyWalletStrings.filterAll.tr()),
                AppSegment(value: 'topup', label: AgencyWalletStrings.filterTopup.tr()),
                AppSegment(value: 'transfer', label: AgencyWalletStrings.filterTransfer.tr()),
                AppSegment(value: 'withdraw', label: AgencyWalletStrings.filterWithdraw.tr()),
              ],
              selected: _type,
              onChanged: (v) => _filter(type: v),
            ),
          ),
          SizedBox(
            height: 40.h,
            child: SingleChildScrollView(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (final (String value, String label) in [
                    ('all', AgencyWalletStrings.statusAll),
                    ('pending', AgencyWalletStrings.requestStatusPending),
                    ('approved', AgencyWalletStrings.requestStatusApproved),
                    ('rejected', AgencyWalletStrings.requestStatusRejected),
                  ])
                    Padding(
                      padding: EdgeInsetsDirectional.only(end: AppSpace.sm.w),
                      child: GestureDetector(
                        key: ValueKey('history_status_$value'),
                        onTap: () => _filter(status: value),
                        child: AppChip(label: label, tone: _status == value ? AppChipTone.accent : AppChipTone.neutral, translate: true),
                      ),
                    ),
                ],
              ),
            ),
          ),
          Expanded(child: _body(context)),
        ],
      ),
    );
  }

  Widget _body(BuildContext context) {
    if (_loading) {
      return ListView(
        padding: EdgeInsets.all(AppSpace.lg.w),
        physics: const NeverScrollableScrollPhysics(),
        children: [for (var i = 0; i < 5; i++) ...[const AppSkeleton(height: 72, radius: AppRadius.md), SizedBox(height: AppSpace.md.h)]],
      );
    }
    if (_failed) return AppErrorView(message: AgencyWalletStrings.loadFailed.tr(), onRetry: _first);
    if (_items.isEmpty) {
      return AppEmptyState(title: (_type == 'all' && _status == 'all' ? AgencyWalletStrings.noMovements : AgencyWalletStrings.noMatchingMovements).tr());
    }
    return RefreshIndicator(
      onRefresh: _first,
      child: ListView(
        controller: _scroll,
        padding: EdgeInsets.all(AppSpace.lg.w),
        children: [
          AppCard(padding: EdgeInsets.zero, child: Column(children: [for (final i in _items) _row(i)])),
          if (_loadingMore) Padding(padding: EdgeInsets.only(top: AppSpace.md.h), child: const AppSkeleton(height: 72, radius: AppRadius.md)),
          if (_next != null && !_loadingMore)
            Padding(
              padding: EdgeInsets.only(top: AppSpace.md.h),
              child: AppButton(key: const ValueKey('history_more'), label: AgencyWalletStrings.loadMore.tr(), variant: AppButtonVariant.secondary, onPressed: _more),
            ),
        ],
      ),
    );
  }
}

import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/agency_wallet_log_entity.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/agency_wallet_log/agency_wallet_log_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/withdraw/wallet_shared_widgets.dart';

/// The agency's OWN wallet ledger (`agencies/agency-wallet-log`) — entirely
/// separate from the host's personal wallet-log shown on the profits/coins
/// screen. Reached only from the agency-wallet [WithdrawScreen] (agency
/// context), mirroring [AgencyWalletLogBloc]'s pagination/refresh pattern
/// after the existing `WalletLogBloc`.
class AgencyWalletLogScreen extends StatefulWidget {
  const AgencyWalletLogScreen({super.key});

  @override
  State<AgencyWalletLogScreen> createState() => _AgencyWalletLogScreenState();
}

class _AgencyWalletLogScreenState extends State<AgencyWalletLogScreen> {
  final AgencyWalletLogBloc _bloc = di<AgencyWalletLogBloc>();
  final ScrollController _scrollController = ScrollController();

  @override
  void initState() {
    super.initState();
    if (_bloc.state.requestState != RequestState.loaded) {
      _bloc.add(const GetAgencyWalletLogEvent(isFirstLoading: true));
    }
    _scrollController.addListener(_onScroll);
  }

  void _onScroll() {
    if (_scrollController.position.pixels >=
        _scrollController.position.maxScrollExtent - 80) {
      if (_bloc.state.canLoadMore) {
        _bloc.add(const GetAgencyWalletLogEvent(isFirstLoading: false));
      }
    }
  }

  @override
  void dispose() {
    _scrollController
      ..removeListener(_onScroll)
      ..dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyStrings.agencyWalletRecord.tr(),
      body: BlocBuilder<AgencyWalletLogBloc, AgencyWalletLogState>(
        bloc: _bloc,
        builder: (context, state) {
          return PaginatedListSection<AgencyWalletLogEntity>(
            requestState: state.requestState,
            data: state.data,
            isPaginating: state.isPaginating,
            scrollController: _scrollController,
            padding: context.paddingSymmetric(horizontal: 20, vertical: 12),
            onRetry: () =>
                _bloc.add(const GetAgencyWalletLogEvent(isFirstLoading: true)),
            onRefresh: () async =>
                _bloc.add(const GetAgencyWalletLogEvent(isRefresh: true)),
            itemBuilder: (item) {
              // Per owner request: a row with no `host` (e.g. a shipping
              // transaction) shows only the title + date + amount — the
              // counterpart is only ever paired alongside a host, never
              // shown on its own.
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
    );
  }
}

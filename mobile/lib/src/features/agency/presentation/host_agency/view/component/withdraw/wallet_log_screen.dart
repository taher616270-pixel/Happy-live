import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/wallet_log_entity.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/wallet_log/wallet_log_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/withdraw/wallet_shared_widgets.dart';

/// Full, paginated history of the host's dollars (`GET agencies/wallet-log`), reached from the "Record" pill of his dollars card in the
/// agency page ([DollarsView]): the one place a host sees everything he ever charged in or out.
class WalletLogScreen extends StatefulWidget {
  const WalletLogScreen({super.key});

  @override
  State<WalletLogScreen> createState() => _WalletLogScreenState();
}

class _WalletLogScreenState extends State<WalletLogScreen> {
  final WalletLogBloc _bloc = di<WalletLogBloc>();
  final ScrollController _scrollController = ScrollController();

  @override
  void initState() {
    super.initState();
    if (_bloc.state.requestState != RequestState.loaded) {
      _bloc.add(const GetWalletLogEvent(isFirstLoading: true));
    }
    _scrollController.addListener(_onScroll);
  }

  void _onScroll() {
    if (_scrollController.position.pixels >=
        _scrollController.position.maxScrollExtent - 80) {
      if (_bloc.state.canLoadMore) {
        _bloc.add(const GetWalletLogEvent(isFirstLoading: false));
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
      title: AgencyStrings.walletRecord.tr(),
      body: BlocBuilder<WalletLogBloc, WalletLogState>(
        bloc: _bloc,
        builder: (context, state) {
          return PaginatedListSection<WalletLogEntity>(
            requestState: state.requestState,
            data: state.data,
            isPaginating: state.isPaginating,
            scrollController: _scrollController,
            padding: context.paddingSymmetric(horizontal: 20, vertical: 12),
            onRetry: () => _bloc.add(const GetWalletLogEvent(isFirstLoading: true)),
            onRefresh: () async =>
                _bloc.add(const GetWalletLogEvent(isRefresh: true)),
            itemBuilder: (item) => LedgerRow(
              title: item.title ?? '',
              amount: (item.amount ?? 0).abs(),
              isCredit: item.isCredit,
              subtitleParts: [item.counterpart ?? ''],
              createdAt: item.createdAt,
            ),
          );
        },
      ),
    );
  }
}

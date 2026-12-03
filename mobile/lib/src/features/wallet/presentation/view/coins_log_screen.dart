import 'package:general/src/features/wallet/presentation/coin_icon.dart';
import 'package:general/src/features/wallet/wallet_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/domain/entities/coins_log_entity.dart';
import 'package:general/src/features/wallet/presentation/bloc/coins_log/coins_log_bloc.dart';

/// Unified coin ledger (`GET /api/coins-log`). Replaces the old narrow bill
/// table that only surfaced admin recharges: this lists every coin movement —
/// gifts, purchases and the daily sign-in reward included.
class CoinsLogScreen extends StatefulWidget {
  const CoinsLogScreen({super.key});

  @override
  State<CoinsLogScreen> createState() => _CoinsLogScreenState();
}

class _CoinsLogScreenState extends State<CoinsLogScreen> {
  final CoinsLogBloc _bloc = di<CoinsLogBloc>();
  final ScrollController _scrollController = ScrollController();

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(_onScroll);
    if (_bloc.state.requestState != RequestState.loaded) {
      _bloc.add(const GetCoinsLogEvent(isFirstLoading: true));
    }
  }

  void _onScroll() {
    if (_scrollController.position.pixels >=
        _scrollController.position.maxScrollExtent - 80) {
      if (_bloc.state.canLoadMore) {
        _bloc.add(const GetCoinsLogEvent(isFirstLoading: false));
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
      title: WalletStrings.coinsRecord.tr(),
      body: BlocBuilder<CoinsLogBloc, CoinsLogState>(
        bloc: _bloc,
        builder: (context, state) {
          return AppAsyncView(
            reqState: state.requestState,
            title: WalletStrings.noRecordsNowTitle.tr(),
            subTitle: WalletStrings.noRecordsNowSubTitle.tr(),
            onTap: () => _bloc.add(const GetCoinsLogEvent()),
            child: RefreshIndicator(
              color: AppRole.primaryEdge,
              backgroundColor: ColorManager.scaffoldBg,
              onRefresh:
                  () async =>
                      _bloc.add(const GetCoinsLogEvent(isRefresh: true)),
              child: ListView.separated(
                controller: _scrollController,
                padding: context.paddingSymmetric(horizontal: 15, vertical: 15),
                physics: const AlwaysScrollableScrollPhysics(),
                itemCount:
                    (state.data?.length ?? 0) + (state.isPaginating ? 1 : 0),
                separatorBuilder: (_, __) => 10.hBox,
                itemBuilder: (context, index) {
                  if (index >= (state.data?.length ?? 0)) {
                    return const AppLoading.inline();
                  }
                  return _CoinsLogItem(item: state.data![index]);
                },
              ),
            ),
          );
        },
      ),
    );
  }
}

class _CoinsLogItem extends StatelessWidget {
  final CoinsLogEntity item;

  const _CoinsLogItem({required this.item});

  @override
  Widget build(BuildContext context) {
    final bool isCredit = item.isCredit ?? ((item.amount ?? 0) >= 0);
    // the amount is text: the roles made for text, which read on the card in every identity (the plain success and danger are fills)
    final Color amountColor = isCredit ? AppRole.successText : AppRole.dangerText;
    final int amount = item.amount ?? 0;
    final String sign = amount > 0 ? '+' : '';

    return Container(
      padding: context.paddingSymmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: 12.radius,
        border: Border.all(color: ColorManager.cardBorderColor, width: 1),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextWidget(
                  item.title ?? '',
                  isTranslate: false,
                  style: context.bodyMedium.w600
                      .size(14)
                      .colorExt(ColorManager.textPrimary),
                ),
                6.hBox,
                TextWidget(
                  item.createdAt ?? '',
                  isTranslate: false,
                  style: context.bodySmall.colorExt(ColorManager.secondaryText),
                ),
              ],
            ),
          ),
          10.wBox,
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              // a signed number reads left to right in every language: in a right-to-left line the sign would land after the digits
              Directionality(
                textDirection: TextDirection.ltr,
                child: TextWidget(
                  '$sign$amount',
                  isTranslate: false,
                  style: context.bodyMedium.w700.size(15).colorExt(amountColor),
                ),
              ),
              4.wBox,
              CoinIcon(size: 18.h),
            ],
          ),
        ],
      ),
    );
  }
}

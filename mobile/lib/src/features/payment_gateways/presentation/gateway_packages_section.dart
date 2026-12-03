import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/payment_gateways/gateway_company_names.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/fetch_coins/fetch_coins_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/fetch_coins/fetch_coins_event.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/fetch_coins/fetch_coins_state.dart';
import 'package:general/src/features/payment_gateways/presentation/buy_package.dart';
import 'package:skeletonizer/skeletonizer.dart';

/// The gateways' coin packages as the block the wallet draws in its coins tab (the wallet asks it to load and to refresh; it owns the
/// list, the loading skeleton and the buy tap).
final PlaceEntry gatewayPackagesSection = PlaceEntry(
  id: 'gateway_packages',
  order: 100,
  feature: 'payment_gateways',
  data: {
    'builder': (BuildContext _) => const GatewayPackagesSection(),
    'load': () {
      if (!di<FetchCoinsBloc>().state.reqState.isLoaded) {
        di<FetchCoinsBloc>().add(const FetchCoinsEvent());
      }
    },
    'refresh': () => di<FetchCoinsBloc>().add(const FetchCoinsEvent()),
  },
);

class GatewayPackagesSection extends StatelessWidget {
  const GatewayPackagesSection({super.key});

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<FetchCoinsBloc, FetchCoinsState>(
      bloc: di<FetchCoinsBloc>(),
      buildWhen: (prev, curr) =>
          prev.reqState != curr.reqState || prev.data != curr.data,
      builder: (context, state) {
        return AppAsyncView(
          isNeedLoadingWidget: true,
          reqState: state.reqState,
          title: StringManager.noDataYet.tr(),
          subTitle: StringManager.pleaseTryAgain.tr(),
          onTap: () {
            di<FetchCoinsBloc>().add(const FetchCoinsEvent());
            Places.call('wallet.balance', {'op': 'refresh'});
          },
          child: Skeletonizer(
            enabled: state.reqState == RequestState.loading,
            child: ListView.builder(
              physics: const NeverScrollableScrollPhysics(),
              itemCount: state.reqState == RequestState.loading
                  ? 5
                  : state.data?.length ?? 0,
              shrinkWrap: true,
              itemBuilder: (context, ind) {
                return Container(
                  margin: context.paddingSymmetric(vertical: 5),
                  child: Material(
                    color: ColorManager.surfaceCardColor,
                    borderRadius: 10.radius,
                    clipBehavior: Clip.antiAlias,
                    child: Theme(
                    data: Theme.of(context)
                        .copyWith(dividerColor: ColorManager.surfaceCardColor),
                    child: state.reqState.isLoading
                        ? Container(
                            width: 40.w, height: 40.h, color: AppRole.surfaceSunken)
                        : ExpansionTile(
                            leading: ImageViewWidget(
                              url: state.data?[ind].photo ?? "",
                              width: 40.w,
                              height: 40.h,
                              boxFit: BoxFit.contain,
                            ),
                            title: TextWidget(
                              GatewayCompanyNames.heading(state.data?[ind].title),
                              isTranslate: false,
                              style: context.bodyMedium.bold
                                  .colorExt(ColorManager.textPrimary),
                            ),
                            children: [
                              Column(
                                children: List.generate(
                                  state.data?[ind].coins?.length ?? 0,
                                  (index) {
                                    final gateway = state.data![ind];
                                    final coin = gateway.coins![index];
                                    return Container(
                                      padding:
                                          context.paddingSymmetric(horizontal: 15),
                                      margin:
                                          context.paddingSymmetric(vertical: 10),
                                      child: Row(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.center,
                                        mainAxisAlignment:
                                            MainAxisAlignment.start,
                                        children: [
                                          PlaceWidget('wallet.coin_icon', args: {'size': 26.h, 'fallbackKind': 'coinsVip'}),
                                          10.wBox,
                                          Expanded(
                                            child: TextWidget(
                                              AppNum.full(coin.coin),
                                              style: context.bodyMedium.bold
                                                  .colorExt(
                                                      ColorManager.textPrimary)
                                                  .size(18),
                                            ),
                                          ),
                                          AppButton.styled(
                                            fontWeight: FontWeight.w500,
                                            fontSize: 16,
                                            backgroundColor: AppRole.amber,
                                            titleColor:
                                                ColorManager.inkOn(AppRole.amber),
                                            onPressed: () async =>
                                                buyGatewayPackage(
                                                    context, gateway, coin),
                                            height: 33.h,
                                            width: 110.w,
                                            title:
                                                "${AppNum.full(coin.usd, maxFractionDigits: 2)} \$",
                                          ),
                                        ],
                                      ),
                                    );
                                  },
                                ),
                              )
                            ],
                          ),
                    ),
                  ),
                );
              },
            ),
          ),
        );
      },
    );
  }
}

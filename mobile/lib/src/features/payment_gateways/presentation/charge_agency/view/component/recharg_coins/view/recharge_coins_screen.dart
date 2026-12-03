import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';
import 'package:general/src/features/payment_gateways/charge_agency_config.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:general/src/features/payment_gateways/gateway_company_names.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/fetch_coins/fetch_coins_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/fetch_coins/fetch_coins_event.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/fetch_coins/fetch_coins_state.dart';
import 'package:general/src/features/payment_gateways/presentation/buy_package.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/host_withdrawel_screen/view/host_withdrawel_screen.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/info_charge_agency/bloc/manager_get_charge_agency_info/get_charge_agency_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/widgets/charge_agency_widgets.dart';

/// Buy balance: the balance strip, the door to the agencies one can buy from, and one card per gateway with its packages shown (no folded rows):
/// a tile per package (the coins) with its price as the button. A frozen agency buys nothing (the server refuses it too).
class RechargeCoinsScreen extends StatefulWidget {
  const RechargeCoinsScreen({super.key});

  @override
  State<RechargeCoinsScreen> createState() => _RechargeCoinsScreenState();
}

class _RechargeCoinsScreenState extends State<RechargeCoinsScreen> {
  @override
  void initState() {
    if (!di<FetchCoinsBloc>().state.shippingReqState.isLoaded) {
      di<FetchCoinsBloc>().add(const FetchCoinsEvent(type: 'shipping'));
    }
    super.initState();
  }

  void _refresh() {
    di<FetchCoinsBloc>().add(const FetchCoinsEvent(type: 'shipping'));
    Places.call('wallet.balance', {'op': 'refresh'});
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: ChargeAgencyStrings.buyBalance.tr(),
      backgroundColor: ColorManager.scaffoldBg,
      actions: [
        if (Places.entries('bill.history').isNotEmpty)
          AppIconButton(
            icon: Icons.history,
            semanticLabel: ChargeAgencyStrings.record.tr(),
            onPressed: () => Places.call('bill.history', {'context': context, 'page': 'recharge'}),
          ),
      ],
      body: BlocBuilder<FetchCoinsBloc, FetchCoinsState>(
        bloc: di<FetchCoinsBloc>(),
        buildWhen: (prev, curr) => prev.shippingReqState != curr.shippingReqState || prev.shippingData != curr.shippingData,
        builder: (context, state) {
          return BlocBuilder<GetChargeAgencyBloc, GetChargeAgencyStates>(
            bloc: di<GetChargeAgencyBloc>(),
            buildWhen: (prev, curr) => prev.myChargeAgencyData != curr.myChargeAgencyData,
            builder: (context, agencyState) {
              final frozen = agencyState.myChargeAgencyData?.isFrozen ?? false;
              final loading = state.shippingReqState == RequestState.loading;
              final gateways = state.shippingData ?? const [];
              return RefreshIndicator(
                onRefresh: () async => _refresh(),
                child: ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: EdgeInsets.all(AppSpace.lg.w),
                  children: [
                    ChargeBalanceStrip(coins: agencyState.myChargeAgencyData?.coins ?? 0),
                    if (frozen) ...[
                      AppSpace.md.hBox,
                      TextWidget(ChargeAgencyStrings.agencyFrozen.tr(), style: context.bodyMedium.w600.colorExt(AppRole.dangerText)),
                    ],
                    if (chargeAgenciesShown.value) ...[
                      AppSpace.md.hBox,
                      AppCard(
                        child: AppListRow(
                          leading: PlaceWidget('wallet.coin_icon', args: {'width': 40.w, 'height': 40.h, 'fallbackKind': 'coinsVip'}),
                          title: ChargeAgencyStrings.shippingFromTheAgency.tr(),
                          onTap: () => showAppBottomSheet(
                            context,
                            bare: true,
                            // HostWithdrawelScreen's scaffold is transparent while the panel paints the page; as a modal it needs its own opaque fill.
                            child: ColoredBox(
                              color: ColorManager.sheetBg,
                              child: const HostWithdrawelScreen(param: CoinsScreenParam(stopTransferButton: true, isFromCoinsScreen: true)),
                            ),
                          ),
                        ),
                      ),
                    ],
                    if (loading)
                      for (var i = 0; i < 2; i++) ...[
                        AppSpace.md.hBox,
                        const AppSkeleton(height: 160, radius: AppRadius.lg),
                      ]
                    else if (state.shippingReqState == RequestState.error)
                      AppErrorView(onRetry: _refresh)
                    else if (gateways.isEmpty)
                      AppEmptyState(
                        icon: Icons.inventory_2_outlined,
                        title: ChargeAgencyStrings.noPackages.tr(),
                        message: ChargeAgencyStrings.noPackagesHint.tr(),
                        actionLabel: ChargeAgencyStrings.retry.tr(),
                        onAction: _refresh,
                      )
                    else
                      for (final gateway in gateways) ...[
                        AppSpace.md.hBox,
                        AppCard(
                          padding: EdgeInsets.all(AppSpace.lg.w),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  ImageViewWidget(url: gateway.photo ?? '', width: 40.w, height: 40.w, radius: AppRadius.md.r, boxFit: BoxFit.contain),
                                  AppSpace.md.wBox,
                                  Expanded(
                                    child: TextWidget(
                                      GatewayCompanyNames.heading(gateway.title),
                                      isTranslate: false,
                                      style: context.bodyMedium.bold.size(16).colorExt(AppRole.textPrimary),
                                    ),
                                  ),
                                ],
                              ),
                              AppSpace.md.hBox,
                              Wrap(
                                spacing: AppSpace.sm.w,
                                runSpacing: AppSpace.sm.h,
                                children: [
                                  for (final coin in gateway.coins ?? const [])
                                    _PackTile(
                                      coins: coin.coin ?? 0,
                                      price: coin.usd,
                                      onBuy: frozen ? null : () => buyGatewayPackage(context, gateway, coin),
                                    ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ],
                  ],
                ),
              );
            },
          );
        },
      ),
    );
  }
}

/// One package: the coins with the coin icon, and the price as the button (half the card's width less the gap).
class _PackTile extends StatelessWidget {
  const _PackTile({required this.coins, required this.price, required this.onBuy});

  final int coins;
  final Object? price;
  final VoidCallback? onBuy;

  @override
  Widget build(BuildContext context) {
    final width = (ScreenUtil().screenWidth - AppSpace.lg.w * 4 - AppSpace.sm.w) / 2;
    return Container(
      width: width,
      padding: EdgeInsets.all(AppSpace.md.w),
      decoration: BoxDecoration(color: AppRole.surfaceSunken, borderRadius: BorderRadius.circular(AppRadius.lg.r)),
      child: Column(
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              PlaceWidget('wallet.coin_icon', args: {'size': 24.h, 'fallbackKind': 'coinsVip'}),
              AppSpace.sm.wBox,
              // a package of 100 billion and past scales down to the width it has, one line, never an overflowing row
              Flexible(
                child: Directionality(
                  textDirection: TextDirection.ltr,
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    child: Text(chargeCoinText(coins), maxLines: 1, style: context.bodyLarge.w700.colorExt(AppRole.textPrimary)),
                  ),
                ),
              ),
            ],
          ),
          AppSpace.sm.hBox,
          AppButton(
            label: price == null ? '' : '${AppNum.full(price, maxFractionDigits: 2)} \$',
            size: AppButtonSize.sm,
            onPressed: onBuy,
          ),
        ],
      ),
    );
  }
}

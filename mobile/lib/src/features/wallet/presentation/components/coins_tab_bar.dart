import 'package:general/src/features/wallet/wallet_routes.dart';
import 'package:general/src/features/wallet/wallet_strings.dart';
import 'package:general/src/features/wallet/wallet_slots.dart';
import 'package:general/src/features/wallet/presentation/coin_icon.dart';
import 'package:general/src/features/wallet/presentation/components/wallet_card_insets.dart';
import 'package:general/src/features/wallet/presentation/components/wallet_record_button.dart';
import 'package:general/src/features/wallet/balance/balance_store.dart';
import 'package:general/src/features/wallet/presentation/bloc/wallet_tab_cubit.dart';
import 'package:general/src/features/wallet/presentation/bloc/my_store/my_store_bloc.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/presentation/view/components/wallet_tabs.dart';

class CoinsTabBar extends StatefulWidget {
  final TabController controller;

  /// Tabs features added after coins/diamonds (the `wallet.tab` place).
  final List<WalletTabEntry> extraTabs;

  const CoinsTabBar({
    required this.controller,
    super.key,
    this.extraTabs = const [],
  });

  @override
  State<CoinsTabBar> createState() => _CoinsTabBarState();
}

class _CoinsTabBarState extends State<CoinsTabBar> {
  @override
  Widget build(BuildContext context) {
    final tabIndex = widget.controller.index;
    // the selected tab a feature added (null: coins); its own card and backdrop, when it brought them
    final extra = WalletTabs.extraAt(widget.extraTabs, tabIndex);

    return BlocBuilder<WalletTabCubit, int>(
      bloc: di<WalletTabCubit>(),
      builder: (context, selectedIndex) {
        final stack = Stack(
          clipBehavior: Clip.none,
          children: [
            if (extra == null)
              _buildBackgroundIcon()
            else if (extra.backdrop != null)
              extra.backdrop!(context),
            _buildTabBar(context, withCard: extra == null || extra.balanceCard != null),

            // The coins card is the wallet's own; a feature's tab draws its own card (or none)
            if (extra == null)
              _buildCoinsUI()
            else if (extra.balanceCard != null)
              Positioned(bottom: -90.h, child: extra.balanceCard!(context)),
          ],
        );
        if (widget.extraTabs.isEmpty) return stack;
        // more than one tab: the strip is the kit's underline on the page colour under the header, the same as the rest of the app
        return Column(children: [_buildStrip(), stack]);
      },
    );
  }

  Widget _buildBackgroundIcon() {
    return Positioned(
      top: -4,
      right: 120,
      child: Opacity(
        opacity: 0.1,
        child: CoinIcon(
          width: 130.w,
          fit: BoxFit.fill,
        ),
      ),
    );
  }

  Widget _buildStrip() {
    return Container(
      width: double.infinity,
      color: ColorManager.scaffoldBg,
      child: AppTabBar(
        kind: AppTabKind.underline,
        controller: widget.controller,
        onTap: (value) => di<WalletTabCubit>().select(value),
        labels: [
          WalletStrings.coins.tr(),
          for (final tab in widget.extraTabs) tab.titleKey.tr(),
        ],
      ),
    );
  }

  Widget _buildTabBar(BuildContext context, {required bool withCard}) {
    // with the strip the band under it is the page's own colour; without it, the header's: the theme's gradient while a named theme is chosen, the panel's bar otherwise
    final paint = widget.extraTabs.isEmpty ? PageHeaderPaint.of(ColorManager.palette.isDark ? Brightness.dark : Brightness.light) : null;
    // the bar's bottom edge goes on: a side-to-side band is the same gradient (each column meets its own colour), a top-to-bottom wash ends in its last colour
    final g = paint?.gradient;
    final Gradient? continued = g is LinearGradient && g.colors.isNotEmpty
        ? (g.begin == Alignment.topCenter ? LinearGradient(colors: [g.colors.last, g.colors.last]) : g)
        : g;
    return Container(
      padding: context.paddingOnly(bottom: withCard ? 50 : 0),
      decoration: BoxDecoration(
        color: continued != null ? null : (widget.extraTabs.isEmpty ? AppRole.bar : ColorManager.scaffoldBg),
        gradient: continued,
        borderRadius: BorderRadius.only(
          bottomRight: Radius.circular(AppRadius.lg.r),
          bottomLeft: Radius.circular(AppRadius.lg.r),
        ),
      ),
      child: SizedBox(height: AppSpace.lg.h, width: double.infinity),
    );
  }

  Widget _buildCoinsUI() {
    return _buildCommonBottomSheet(
      valueBuilder: (balance) => AppNum.adaptive(balance.coins, floor: true),
      onTap: _recordTap(context),
    );
  }

  VoidCallback? _recordTap(BuildContext context) {
    return () => Navigator.pushNamed(context, WalletRoutes.coinsLogScreen);
  }

  Widget _buildCommonBottomSheet({
    required String Function(BalanceSnapshot balance) valueBuilder,
    required VoidCallback? onTap,
  }) {
    // the screen's width less the same margin on both sides: centred on every phone, in both directions
    return Positioned(
      left: 0,
      right: 0,
      bottom: -90.h,
      child: Container(
        constraints: BoxConstraints(minHeight: 125.h),
        margin: EdgeInsetsDirectional.symmetric(horizontal: WalletCardInsets.edge),
        padding: EdgeInsetsDirectional.all(WalletCardInsets.inner),
        decoration: BoxDecoration(
          color: ColorManager.surfaceCardColor,
          borderRadius: 10.radius,
          border: Border.all(color: ColorManager.cardBorderColor, width: WalletCardInsets.border),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Flexible(
                  child: TextWidget(WalletStrings.coins.tr(),
                      style: context.bodyMedium
                          .size(16)
                          .w600
                          .colorExt(ColorManager.textPrimary)),
                ),
                if (onTap != null) WalletRecordButton(onTap: onTap),
              ],
            ),
            8.hBox,
            Row(
              children: [
                CoinIcon(size: 30),
                5.wBox,
                ValueListenableBuilder<BalanceSnapshot>(
                  valueListenable: di<MyStoreBloc>().store.snapshot,
                  builder: (context, balance, _) {
                    return ConstrainedBox(
                      constraints: BoxConstraints(
                        maxWidth: ScreenUtil().screenWidth * 0.6,
                        minWidth: 1,
                      ),
                      child: FittedBox(
                        fit: BoxFit.scaleDown,
                        alignment: AlignmentGeometry.topRight,
                        child: TextWidget(
                          valueBuilder(balance),
                          style: context.bodyMedium
                              .size(30)
                              .w700
                              .colorExt(ColorManager.textPrimary),
                        ),
                      ),
                    );
                  },
                ),
              ],
            ),
            8.hBox,
          ],
        ),
      ),
    );
  }
}

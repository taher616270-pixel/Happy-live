import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/domain/entity/vip_bag_item_entity.dart';
import 'package:general/src/features/vip/domain/entity/vip_center_entity.dart' as catalog;
import 'package:general/src/features/vip/presentation/center/vip_center_logic.dart';
import 'package:general/src/features/vip/presentation/center/vip_panel.dart';
import 'package:general/src/features/vip/presentation/center/vip_reload.dart';
import 'package:general/src/features/vip/vip_parameters.dart';
import 'package:general/src/features/vip/vip_plural.dart';
import 'package:general/src/features/vip/vip_price.dart';
import 'package:general/src/features/vip/vip_routes.dart';
import 'package:general/src/features/vip/vip_strings.dart';

/// The VIP store: one tab per level, swiped left and right. Each tab is the level's own page (its background, badge, length, the privileges it
/// carries) and, under it, the price with one button: Buy, Renew (the level that runs now) or Recharge (the balance does not reach the price).
class VipStoreScreen extends StatefulWidget {
  const VipStoreScreen({super.key, this.parameter});

  final NavigateVipParameter? parameter;

  @override
  State<VipStoreScreen> createState() => _VipStoreScreenState();
}

class _VipStoreScreenState extends State<VipStoreScreen> {
  int? _balance;

  @override
  void initState() {
    super.initState();
    final center = di<VipCenterBloc>();
    if (center.state.requestState != RequestState.loaded) center.add(const GetVipCenterEvent());
    center.add(const GetVipBagEvent());
    if (di<GetVipThemeSettingsBloc>().state.state != RequestState.loaded) di<GetVipThemeSettingsBloc>().add(const GetVipThemeSettingsEvent());
    _loadBalance();
  }

  /// The wallet answers the balance (the store knows no wallet): without one the bar never says "you need more".
  Future<void> _loadBalance() async {
    final answer = await Places.call('wallet.spend_quote', const <String, Object?>{});
    final Object? balance = answer?['balance'];
    if (mounted && balance is int) setState(() => _balance = balance);
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      showAppBar: false,
      backgroundColor: VipDark.page,
      body: BlocBuilder<VipCenterBloc, VipStates>(
        bloc: di<VipCenterBloc>(),
        builder: (context, state) {
          final levels = VipCenterLogic.sorted(state.vip);
          if (levels.isEmpty) {
            return VipPanel(
              child: Column(children: [
                VipPanelHeader(title: VipStrings.vipStore.tr()),
                Expanded(child: state.requestState.isLoading ? const AppLoading() : AppPullable(onRefresh: VipReload.center, child: VipEmptyState(title: VipStrings.noLevels.tr(), message: VipStrings.noLevelsSub.tr()))),
              ]),
            );
          }
          final VipBagItemEntity? mine = VipCenterLogic.running(state.vipBag);
          final int myLevel = mine?.vip?.level ?? -1;
          final int wanted = widget.parameter?.vip ?? (myLevel >= 0 ? myLevel : (levels.first.level ?? 0));
          final int index = levels.indexWhere((l) => l.level == wanted);
          return _Tabs(key: ValueKey(levels.length), levels: levels, mine: mine, initial: index < 0 ? 0 : index, balance: _balance);
        },
      ),
    );
  }
}

class _Tabs extends StatefulWidget {
  const _Tabs({super.key, required this.levels, required this.mine, required this.initial, required this.balance});

  final List<catalog.VipCenterEntity> levels;
  final VipBagItemEntity? mine;
  final int initial;
  final int? balance;

  @override
  State<_Tabs> createState() => _TabsState();
}

class _TabsState extends State<_Tabs> with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(length: widget.levels.length, vsync: this, initialIndex: widget.initial);
  late final PageController _pages = PageController(initialPage: widget.initial);

  @override
  void dispose() {
    _pages.dispose();
    _tabs.dispose();
    super.dispose();
  }

  void _toMyCenter(BuildContext context) {
    final nav = Navigator.of(context);
    var found = false;
    nav.popUntil((route) {
      if (route.settings.name == VipRoutes.vipScreen || route.isFirst) {
        found = route.settings.name == VipRoutes.vipScreen;
        return true;
      }
      return false;
    });
    if (!found) nav.pushNamed(VipRoutes.vipScreen);
  }

  @override
  Widget build(BuildContext context) {
    final bg = di<GetVipThemeSettingsBloc>();
    return BlocBuilder<GetVipThemeSettingsBloc, GetVipThemeSettingsState>(
      bloc: bg,
      builder: (context, themes) => Column(
        children: [
          Expanded(
            child: Stack(
              children: [
                PageView(
                  controller: _pages,
                  // the tab follows the swipe; a tap on a tab jumps the page (see the tab bar's onTap)
                  onPageChanged: (i) {
                    if (_tabs.index != i) _tabs.animateTo(i);
                  },
                  children: [
                    for (final l in widget.levels)
                      VipPanel(
                        backgroundUrl: l.level == null ? null : themes.getBackgroundForVip(l.level!),
                        child: _LevelPage(level: l, mine: widget.mine),
                      ),
                  ],
                ),
                PositionedDirectional(
                  top: 0,
                  start: 0,
                  end: 0,
                  child: Column(
                    children: [
                      VipPanelHeader(
                        title: VipStrings.vipStore.tr(),
                        trailing: _MyCenter(onTap: () => _toMyCenter(context)),
                      ),
                      SizedBox(
                        height: 52.h,
                        child: AppTabBar(kind: AppTabKind.onMedia, isScrollable: true, controller: _tabs, onTap: _pages.jumpToPage, labels: [for (final l in widget.levels) l.name ?? '']),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          ListenableBuilder(
            listenable: _tabs,
            builder: (context, _) => _Bar(level: widget.levels[_tabs.index], mine: widget.mine, balance: widget.balance),
          ),
        ],
      ),
    );
  }
}

class _MyCenter extends StatelessWidget {
  const _MyCenter({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsetsDirectional.only(end: AppSpace.xs.w),
      child: Material(
        color: VipDark.card.withValues(alpha: 0.85),
        borderRadius: BorderRadius.circular(AppRadius.full.r),
        child: InkWell(
          borderRadius: BorderRadius.circular(AppRadius.full.r),
          onTap: onTap,
          child: Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.xs.h),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Icon(Icons.workspace_premium_outlined, size: 14.r, color: VipDark.text),
              SizedBox(width: AppSpace.xs.w),
              Text(VipStrings.myCenter.tr(), style: context.bodySmall.size(12).w600.colorExt(VipDark.text)),
            ]),
          ),
        ),
      ),
    );
  }
}

class _LevelPage extends StatelessWidget {
  const _LevelPage({required this.level, required this.mine});

  final catalog.VipCenterEntity level;
  final VipBagItemEntity? mine;

  @override
  Widget build(BuildContext context) {
    final AppLevelColors? colors = vipTierColors(level.colors);
    final count = VipCenterLogic.privilegeCount(level);
    final bool isMine = mine != null && mine!.vip?.level == level.level;
    final int? left = isMine ? VipCenterLogic.daysLeft(mine!) : null;
    final privileges = level.privilgesData ?? const <catalog.PrivilegsEntity>[];
    final double cell = (MediaQuery.sizeOf(context).width - 2 * AppSpace.lg.w - 2 * AppSpace.md.r) / 3;
    return ListView(
      padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top + 44.h + 52.h + AppSpace.sm.h, bottom: AppSpace.lg.h),
      children: [
        Center(
          child: AppLevelHero(
            emblem: VipEmblem(url: level.img1 ?? ''),
            title: level.name ?? '',
            colors: colors,
            pill: vipDays(level.expire ?? 0),
            status: isMine && left != null ? vipYourLevelDaysLeft(left) : null,
            caption: vipIncludesPrivileges(count.have, count.total),
          ),
        ),
        SizedBox(height: AppSpace.lg.h),
        if (privileges.isNotEmpty)
          Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
            child: DecoratedBox(
              decoration: BoxDecoration(
                color: VipDark.card.withValues(alpha: 0.85),
                borderRadius: BorderRadius.circular(AppRadius.lg.r),
                border: Border.all(color: (colors ?? AppLevelColors.roles()).color, width: 1.5),
              ),
              child: Padding(
                padding: EdgeInsets.all(AppSpace.md.r),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Row(children: [
                      Expanded(child: Text(level.name ?? '', style: context.bodyMedium.size(15).w700.colorExt((colors ?? AppLevelColors.roles()).light))),
                      Text(vipPrivilegesOf(count.have, count.total), style: context.bodySmall.size(13).colorExt(VipDark.textSecondary)),
                    ]),
                    SizedBox(height: AppSpace.md.h),
                    Wrap(runSpacing: AppSpace.md.h, children: [
                      for (final p in privileges) SizedBox(width: cell, child: VipPrivilegeCell(privilege: p, colors: colors)),
                    ]),
                  ],
                ),
              ),
            ),
          ),
      ],
    );
  }
}

class _Bar extends StatelessWidget {
  const _Bar({required this.level, required this.mine, required this.balance});

  final catalog.VipCenterEntity level;
  final VipBagItemEntity? mine;
  final int? balance;

  @override
  Widget build(BuildContext context) {
    final int price = level.price ?? 0;
    final bool renew = mine != null && mine!.vip?.level == level.level;
    final bool short = balance != null && balance! < price;
    return BlocBuilder<BuyVipBloc, BuyVipState>(
      bloc: di<BuyVipBloc>(),
      builder: (context, buy) => AppStoreBottomBar(
        price: AppNum.full(price),
        unit: vipCoinsUnit(price).toLowerCase(),
        currencyIcon: Places.entry('wallet.coin_icon', 'coin') == null ? null : PlaceWidget('wallet.coin_icon', args: {'height': 26.r, 'width': 26.r}),
        note: VipStrings.forDays.tr(namedArgs: {'days': vipDays(level.expire ?? 0)}),
        shortfall: short ? VipStrings.youNeedMoreCoins.tr(namedArgs: {'amount': AppNum.full(price - balance!)}) : null,
        actionLabel: (short ? VipStrings.recharge : (renew ? VipStrings.renew : VipStrings.buy)).tr(),
        action: short ? AppStoreAction.outlined : (renew ? AppStoreAction.light : AppStoreAction.primary),
        colors: vipTierColors(level.colors),
        loading: buy.requestState == RequestState.loading,
        onAction: short ? () => Places.call('wallet.open', {'context': context}) : () => _buy(context),
      ),
    );
  }

  /// The wallet confirms the spend first (the price and the balance after it); only an approval buys.
  Future<void> _buy(BuildContext context) async {
    final approval = await Places.call('wallet.confirm_spend', {
      'context': context,
      'title': VipStrings.confirmThePurchase.tr(),
      'price': parseVipPrice(level.price),
      'preview': _ProductCard(level: level),
    });
    if (approval?['approved'] != true || !context.mounted) return;
    di<BuyVipBloc>().add(BuyVipEvent(type: '0', vipId: '${level.id}', context: context, price: approval?['price'] as int?));
  }
}

/// The product in the purchase dialog: the level's badge, its name and length, and how many of the privileges it carries.
class _ProductCard extends StatelessWidget {
  const _ProductCard({required this.level});

  final catalog.VipCenterEntity level;

  @override
  Widget build(BuildContext context) {
    final count = VipCenterLogic.privilegeCount(level);
    return DecoratedBox(
      decoration: BoxDecoration(color: AppRole.surfaceSunken, borderRadius: BorderRadius.circular(AppRadius.md.r)),
      child: Padding(
        padding: EdgeInsets.all(AppSpace.sm.r),
        child: Row(children: [
          VipEmblem(url: level.img1 ?? '', size: 56.r),
          SizedBox(width: AppSpace.sm.w),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
              Text(VipStrings.levelAndDays.tr(namedArgs: {'name': level.name ?? '', 'days': vipDays(level.expire ?? 0)}), maxLines: 2, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(16).w700.colorExt(AppRole.textPrimary)),
              Text(vipIncludesPrivileges(count.have, count.total), style: context.bodySmall.size(13).colorExt(AppRole.textSecondary)),
            ]),
          ),
        ]),
      ),
    );
  }
}

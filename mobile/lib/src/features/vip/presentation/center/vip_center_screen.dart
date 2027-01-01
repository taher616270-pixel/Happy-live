import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/domain/entity/vip_bag_item_entity.dart';
import 'package:general/src/features/vip/domain/entity/vip_center_entity.dart' as catalog;
import 'package:general/src/features/vip/presentation/center/vip_center_cubit.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_logic.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';
import 'package:general/src/features/vip/presentation/center/vip_panel.dart';
import 'package:general/src/features/vip/presentation/center/vip_reload.dart';
import 'package:general/src/features/vip/vip_parameters.dart';
import 'package:general/src/features/vip/vip_plural.dart';
import 'package:general/src/features/vip/vip_routes.dart';
import 'package:general/src/features/vip/vip_strings.dart';

/// The VIP centre: the first screen of the VIP. The level that runs (its badge, the days left, "Renew"), the privileges it gives, the next level,
/// the gift history, and three doors: the settings, the bag and the store. Someone with no running level sees the pitch and what a VIP gets.
class VipCenterScreen extends StatefulWidget {
  const VipCenterScreen({super.key});

  @override
  State<VipCenterScreen> createState() => _VipCenterScreenState();
}

class _VipCenterScreenState extends State<VipCenterScreen> {
  @override
  void initState() {
    super.initState();
    final center = di<VipCenterBloc>();
    if (center.state.requestState != RequestState.loaded) center.add(const GetVipCenterEvent());
    center.add(const GetVipBagEvent());
    if (di<GetVipThemeSettingsBloc>().state.state != RequestState.loaded) di<GetVipThemeSettingsBloc>().add(const GetVipThemeSettingsEvent());
    di<VipCenterCubit>()
      ..loadSettings()
      ..loadGifts();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      showAppBar: false,
      backgroundColor: VipDark.page,
      body: BlocBuilder<VipCenterBloc, VipStates>(
        bloc: di<VipCenterBloc>(),
        builder: (context, state) => BlocBuilder<VipCenterCubit, VipCenterViewState>(
          bloc: di<VipCenterCubit>(),
          builder: (context, view) {
            final bool loading = state.requestState.isLoading && state.vip.isEmpty;
            final VipBagItemEntity? mine = VipCenterLogic.running(state.vipBag);
            final catalog.VipCenterEntity? level = mine == null ? null : VipCenterLogic.levelOf(state.vip, mine);
            return VipPanel(
              backgroundUrl: level?.level == null ? null : di<GetVipThemeSettingsBloc>().state.getBackgroundForVip(level!.level!),
              child: Column(
                children: [
                  VipPanelHeader(title: VipStrings.vipCenter.tr()),
                  Expanded(
                    child: loading
                        ? const AppLoading()
                        : state.vip.isEmpty
                            ? AppPullable(
                                onRefresh: VipReload.center,
                                child: state.requestState.isError
                                    ? AppErrorView(titleStyle: VipDark.emptyTitle(context), messageStyle: VipDark.emptyMessage(context), onRetry: () => di<VipCenterBloc>().add(const GetVipCenterEvent()))
                                    : VipEmptyState(title: VipStrings.noLevels.tr(), message: VipStrings.noLevelsSub.tr()),
                              )
                            : _Body(levels: state.vip, bag: state.vipBag, mine: mine, level: level, view: view),
                  ),
                  if (state.vip.isNotEmpty) _Doors(bag: state.vipBag, level: level),
                ],
              ),
            );
          },
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({required this.levels, required this.bag, required this.mine, required this.level, required this.view});

  final List<catalog.VipCenterEntity> levels;
  final List<VipBagItemEntity> bag;
  final VipBagItemEntity? mine;
  final catalog.VipCenterEntity? level;
  final VipCenterViewState view;

  @override
  Widget build(BuildContext context) {
    final AppLevelColors? colors = level == null ? null : vipTierColors(level!.colors);
    final int? left = mine == null ? null : VipCenterLogic.daysLeft(mine!);
    final String name = (level?.name?.isNotEmpty ?? false) ? level!.name! : (mine?.vip?.name ?? '');
    final String img = level?.img1 ?? mine?.vip?.img ?? '';
    return ListView(
      padding: EdgeInsetsDirectional.only(start: AppSpace.lg.w, end: AppSpace.lg.w, bottom: AppSpace.lg.h),
      children: [
        Center(
          child: mine == null
              ? AppLevelHero(
                  emblem: VipEmblem(url: levels.isEmpty ? '' : (VipCenterLogic.sorted(levels).first.img1 ?? '')),
                  title: VipStrings.joinVip.tr(),
                  caption: VipStrings.joinVipPitch.tr(),
                  locked: true,
                )
              : AppLevelHero(
                  emblem: VipEmblem(url: img),
                  title: name,
                  colors: colors,
                  caption: left == null
                      ? null
                      : (mine!.totalDays > 0
                          ? vipDaysLeftOf(left, mine!.totalDays)
                          : vipDaysLeftOnly(left)),
                  progress: VipCenterLogic.progress(mine!),
                  actionLabel: VipStrings.renew.tr(),
                  actionIcon: Icons.refresh_rounded,
                  onAction: () => Navigator.pushNamed(context, VipRoutes.storeScreen, arguments: NavigateVipParameter(vip: level?.level)),
                ),
        ),
        SizedBox(height: AppSpace.lg.h),
        if (mine == null) _WhatYouGet(rows: view.settings.rows) else _MyPrivileges(view: view, colors: colors),
        if (mine != null) ...[
          SizedBox(height: AppSpace.md.h),
          _Next(levels: levels, current: level),
        ],
        SizedBox(height: AppSpace.md.h),
        _GiftHistory(view: view),
      ],
    );
  }
}

/// The dark framed card the lists of the centre sit in.
class _Card extends StatelessWidget {
  const _Card({required this.child, this.title, this.count});

  final Widget child;
  final String? title;
  final String? count;

  @override
  Widget build(BuildContext context) {
    final Color ink = VipDark.text;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: VipDark.card.withValues(alpha: 0.9),
        borderRadius: BorderRadius.circular(AppRadius.lg.r),
        border: Border.all(color: VipDark.border),
      ),
      child: Padding(
        padding: EdgeInsets.all(AppSpace.md.r),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (title != null)
              Padding(
                padding: EdgeInsets.only(bottom: AppSpace.sm.h),
                child: Row(children: [
                  Expanded(child: Text(title!, style: context.bodyMedium.size(16).w700.colorExt(ink))),
                  if (count != null) Text(count!, style: context.bodySmall.size(13).colorExt(VipDark.textSecondary)),
                ]),
              ),
            child,
          ],
        ),
      ),
    );
  }
}

class _MyPrivileges extends StatelessWidget {
  const _MyPrivileges({required this.view, required this.colors});

  final VipCenterViewState view;
  final AppLevelColors? colors;

  @override
  Widget build(BuildContext context) {
    final List<VipSettingRow> mine = [for (final r in view.settings.rows) if (r.unlocked) r];
    if (mine.isEmpty) return const SizedBox.shrink();
    return _Card(
      title: VipStrings.myPrivileges.tr(),
      count: vipPrivilegesOf(view.settings.unlocked, view.settings.total),
      child: Column(children: [
        for (var i = 0; i < mine.length; i++)
          AppSettingRow(
            icon: Icons.workspace_premium_outlined,
            leading: vipRowLeading(mine[i].img1, (colors ?? AppLevelColors.roles()).color),
            title: mine[i].name,
            subtitle: mine[i].title.isEmpty ? null : mine[i].title,
            statusLabel: (mine[i].isOn ? VipStrings.on : VipStrings.off).tr(),
            statusOn: mine[i].isOn,
            colors: colors,
            divider: i != mine.length - 1,
          ),
      ]),
    );
  }
}

class _WhatYouGet extends StatelessWidget {
  const _WhatYouGet({required this.rows});

  final List<VipSettingRow> rows;

  @override
  Widget build(BuildContext context) {
    if (rows.isEmpty) return const SizedBox.shrink();
    return _Card(
      title: VipStrings.whatYouGet.tr(),
      count: rows.length == 1 ? VipStrings.onePrivilege.tr() : vipPrivileges(rows.length),
      child: Wrap(
        alignment: WrapAlignment.start,
        runSpacing: AppSpace.md.h,
        children: [
          for (final r in rows)
            SizedBox(
              width: (MediaQuery.sizeOf(context).width - 2 * AppSpace.lg.w - 2 * AppSpace.md.r) / 3,
              child: VipPrivilegeCell(privilege: catalog.PrivilegsEntity(id: r.type, name: r.name, title: r.title, img1: r.img1, img2: r.img2, active: true)),
            ),
        ],
      ),
    );
  }
}

class _Next extends StatelessWidget {
  const _Next({required this.levels, required this.current});

  final List<catalog.VipCenterEntity> levels;
  final catalog.VipCenterEntity? current;

  @override
  Widget build(BuildContext context) {
    final catalog.VipCenterEntity? next = VipCenterLogic.next(levels, current?.level);
    if (next == null) return const SizedBox.shrink();
    final added = VipCenterLogic.addedBy(next, current);
    return AppNextLevelCard(
      emblem: VipEmblem(url: next.img1 ?? ''),
      caption: VipStrings.nextLevel.tr(),
      title: next.name ?? '',
      tag: VipStrings.inTheStore.tr(),
      colors: vipTierColors(next.colors),
      unlockMarks: [for (final p in added.take(2)) VipPrivilegeGlyph(img: p.img1, size: 24)],
      unlocksLead: added.isEmpty ? null : (added.length == 1 ? VipStrings.unlocksOnePrivilege.tr() : vipUnlocksPrivileges(added.length)),
      unlocksItems: added.isEmpty ? null : added.map((p) => p.name).join(', '),
      onTap: () => Navigator.pushNamed(context, VipRoutes.storeScreen, arguments: NavigateVipParameter(vip: next.level)),
    );
  }
}

class _GiftHistory extends StatelessWidget {
  const _GiftHistory({required this.view});

  final VipCenterViewState view;

  @override
  Widget build(BuildContext context) {
    final Color ink = VipDark.text;
    return _Card(
      title: VipStrings.giftHistory.tr(),
      child: view.giftsState.isLoading && view.gifts.isEmpty
          ? const AppLoading.inline()
          : view.gifts.isEmpty
              ? Text(VipStrings.noGiftsYet.tr(), style: context.bodySmall.size(13).colorExt(VipDark.textSecondary))
              : Column(children: [
                  for (final g in view.gifts.take(5))
                    Padding(
                      padding: EdgeInsets.symmetric(vertical: AppSpace.xs.h),
                      child: Row(children: [
                        Icon(g.sent ? Icons.card_giftcard_rounded : Icons.redeem_rounded, size: 18.r, color: VipDark.textSecondary),
                        SizedBox(width: AppSpace.sm.w),
                        Expanded(
                          child: Text(
                            (g.sent ? VipStrings.giftSentTo : VipStrings.giftReceivedFrom).tr(namedArgs: {'name': g.userName}),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: context.bodyMedium.size(14).colorExt(ink),
                          ),
                        ),
                        Text(
                          [if (g.level != null) VipStrings.vipLevelName.tr(namedArgs: {'level': '${g.level}'}), vipDays(g.days)].join(' - '),
                          style: context.bodySmall.size(12).colorExt(VipDark.textSecondary),
                        ),
                      ]),
                    ),
                ]),
    );
  }
}

/// The three doors under the centre: the settings, the bag (with the count of what is in it) and the store.
class _Doors extends StatelessWidget {
  const _Doors({required this.bag, required this.level});

  final List<VipBagItemEntity> bag;
  final catalog.VipCenterEntity? level;

  @override
  Widget build(BuildContext context) {
    final int inBag = VipCenterLogic.bagRows(bag).length;
    return Padding(
      padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.sm.h, AppSpace.lg.w, AppSpace.lg.h + MediaQuery.paddingOf(context).bottom),
      child: Row(children: [
        Expanded(
          child: AppEntryTile(
            icon: Icons.settings_outlined,
            title: VipStrings.vipSettings.tr(),
            subtitle: VipStrings.setYourPrivileges.tr(),
            style: AppEntryStyle.framed,
            colors: level == null ? null : vipTierColors(level!.colors),
            onTap: () => Navigator.pushNamed(context, VipRoutes.settingsScreen),
          ),
        ),
        SizedBox(width: AppSpace.sm.w),
        Expanded(
          child: AppEntryTile(
            icon: Icons.shopping_bag_outlined,
            title: VipStrings.vipBag.tr(),
            subtitle: inBag == 0 ? VipStrings.bagEmptyShort.tr() : VipStrings.itemsCount.tr(namedArgs: {'count': '$inBag'}),
            onTap: () => Navigator.pushNamed(context, VipRoutes.bagScreen),
          ),
        ),
        SizedBox(width: AppSpace.sm.w),
        Expanded(
          child: AppEntryTile(
            icon: Icons.storefront_outlined,
            title: VipStrings.vipStore.tr(),
            subtitle: VipStrings.buyOrRenew.tr(),
            style: AppEntryStyle.filled,
            onTap: () => Navigator.pushNamed(context, VipRoutes.storeScreen),
          ),
        ),
      ]),
    );
  }
}

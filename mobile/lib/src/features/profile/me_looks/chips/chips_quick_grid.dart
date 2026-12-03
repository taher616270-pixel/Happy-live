import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/features/profile/me_looks/me_menu_table.dart';
import 'package:general/src/features/profile/me_looks/me_colors.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_metrics.dart';

/// Chips (NEXO) profile mid-section: the two gradient chips ("Wealth Level" /
/// "VIP Club"), the 4-tile quick grid (Tasks/Store/My Items/Invite Friends),
/// and the pink coins banner row — per the design brief's light profile
/// screen. Every destination/action here is copied unchanged from
/// [GridMenuGrid]'s matching items (check-in/tasks, store, bag, invite) —
/// visuals only.
class ChipsQuickGrid extends StatelessWidget {
  final MyDataEntity data;

  const ChipsQuickGrid({super.key, required this.data});

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        // The balance leads. It is the number a user opens this tab to read,
        // and it was sitting under two promotional chips and a tile row.
        _CoinsBanner(),
        16.hBox,
        _WealthVipChipsRow(),
        16.hBox,
        _QuickTilesRow(data: data),
      ],
    );
  }
}

class _WealthVipChipsRow extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    final levels = profileMenuEntries
        .visible()
        .where((e) => e.id == 'levels')
        .firstOrNull;
    final vip = profileMenuEntries
        .visible()
        .where((e) => e.id == 'vip')
        .firstOrNull;
    return Container(
      margin: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      child: Row(
        children: [
          if (levels != null) ...[
            Expanded(
              child: _GradientChip(
                icon: Icons.diamond_outlined,
                label: MeStrings.wealth.tr(),
                gradient: MeColors.wealthGradient,
                onTap: () => levels.onTap(context),
              ),
            ),
            10.wBox,
          ],
          if (vip != null)
            Expanded(
              child: _GradientChip(
                icon: Icons.workspace_premium_outlined,
                label: meMenuTitle(vip, MeMenuSkin.chips).tr(),
                gradient: MeColors.vipGoldGradient,
                onTap: () => vip.onTap(context),
              ),
            ),
        ],
      ),
    );
  }
}

class _GradientChip extends StatelessWidget {
  final IconData icon;
  final String label;
  final List<Color> gradient;
  final VoidCallback onTap;

  const _GradientChip({
    required this.icon,
    required this.label,
    required this.gradient,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(AppRadius.lg.r),
      child: Container(
        padding: EdgeInsets.symmetric(horizontal: MeSpace.fourteen.w, vertical: AppSpace.md.h),
        decoration: BoxDecoration(
          gradient: LinearGradient(colors: gradient),
          borderRadius: BorderRadius.circular(AppRadius.lg.r),
        ),
        child: Row(
          children: [
            // The chip is filled with its own ramp; a gold one is a light
            // surface and white on it is not an icon.
            Icon(icon, color: ColorManager.inkOn(gradient.first), size: 20.sp),
            8.wBox,
            Expanded(
              child: Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  color: ColorManager.inkOn(gradient.first),
                  fontSize: 13.sp,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _QuickTilesRow extends StatelessWidget {
  final MyDataEntity data;

  const _QuickTilesRow({required this.data});

  @override
  Widget build(BuildContext context) {
    final dailyPrize = profileMenuEntries
        .visible()
        .where((e) => e.id == 'daily_prize')
        .firstOrNull;
    final invite = profileMenuEntries
        .visible()
        .where((e) => e.id == 'invite_code')
        .firstOrNull;
    ProfileMenuEntry? byId(String id) =>
        profileMenuEntries.visible().where((e) => e.id == id).firstOrNull;
    final mall = byId('mall');
    // a row the chips look does not draw (the bag is the mico look's tile) is not a tile here either
    final bagRow = byId('bag');
    final bag = bagRow != null && meMenuSpot(bagRow, MeMenuSkin.chips) != MeMenuSpot.hidden ? bagRow : null;
    final tiles = <_TileData>[
      // The daily check-in row that its feature registers in the profile menu.
      if (dailyPrize != null)
        _TileData(
          icon: Icons.assignment_outlined,
          color: AppRole.info,
          label: MeStrings.tasks.tr(),
          onTap: () => dailyPrize.onTap(context),
        ),
      if (mall != null)
        _TileData(
          icon: Icons.storefront_outlined,
          color: AppRole.warning,
          label: meMenuTitle(mall, MeMenuSkin.chips).tr(),
          onTap: () => mall.onTap(context),
        ),
      if (bag != null)
        _TileData(
          icon: Icons.inventory_2_outlined,
          color: AppRole.success,
          label: meMenuTitle(bag, MeMenuSkin.chips).tr(),
          onTap: () => bag.onTap(context),
        ),
      // The invitation row that its feature registers in the profile menu
      // (also hidden per user by `show_invite_code`).
      if (invite != null && invite.visible?.call(context) != false)
        _TileData(
          icon: Icons.person_add_alt_outlined,
          color: AppRole.actionInk,
          label: MeStrings.inviteFriendsTitle.tr(),
          onTap: () => invite.onTap(context),
        ),
    ];

    return Container(
      margin: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      padding: EdgeInsets.symmetric(vertical: MeSpace.fourteen.h),
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: BorderRadius.circular(AppRadius.lg.r),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceAround,
        children: [for (final tile in tiles) _QuickTile(data: tile)],
      ),
    );
  }
}

class _TileData {
  final IconData icon;
  final Color color;
  final String label;
  final VoidCallback onTap;

  const _TileData({
    required this.icon,
    required this.color,
    required this.label,
    required this.onTap,
  });
}

class _QuickTile extends StatelessWidget {
  final _TileData data;

  const _QuickTile({required this.data});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: data.onTap,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            height: 44.h,
            width: 44.w,
            decoration: BoxDecoration(
              color: data.color.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(MeRadius.twelve.r),
            ),
            child: Icon(data.icon, color: data.color, size: 22.sp),
          ),
          6.hBox,
          Text(
            data.label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              color: ColorManager.secondaryText,
              fontSize: 11.sp,
            ),
          ),
        ],
      ),
    );
  }
}

class _CoinsBanner extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<Map<String, Object?>?>(
      valueListenable: PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot'),
      builder: (context, balance, _) {
        return InkWell(
          onTap: () => Places.call('wallet.open', {'context': context}),
          borderRadius: BorderRadius.circular(AppRadius.lg.r),
          child: Container(
            margin: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: MeSpace.fourteen.h),
            decoration: BoxDecoration(
              gradient: LinearGradient(
                colors: MeColors.coinGradient,
              ),
              borderRadius: BorderRadius.circular(AppRadius.lg.r),
            ),
            child: Row(
              children: [
                PlaceWidget('wallet.coin_icon', args: {'size': 26.sp}),
                10.wBox,
                Expanded(
                  child: Text(
                    MeStrings.coins.tr(),
                    style: TextStyle(
                      // Gold is a light surface; white on it is not text.
                      color: ColorManager.inkOn(
                          MeColors.coinGradient.first),
                      fontSize: 14.sp,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                Text(
                  ((balance?['coins'] as int?) ?? 0).toString(),
                  style: TextStyle(
                    color: ColorManager.inkOn(
                        MeColors.coinGradient.first),
                    fontSize: 15.sp,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                6.wBox,
                Icon(Icons.arrow_forward_ios,
                    color: ColorManager.inkOn(
                        MeColors.coinGradient.first),
                    size: 12.sp),
              ],
            ),
          ),
        );
      },
    );
  }
}

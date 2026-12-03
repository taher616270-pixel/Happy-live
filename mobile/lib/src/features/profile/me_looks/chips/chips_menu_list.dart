import 'package:general/src/features/profile/me_looks/me_blocked_list.dart';
import 'package:general/src/features/profile/me_looks/me_menu_table.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_metrics.dart';

/// Chips (NEXO) profile menu list: the remaining shortcut items
/// (family/badge/agency/feedback) plus block list/about us/settings — a
/// single flat list, per the design brief's "menu list" description. Coins
/// and invite-friends live in [ChipsQuickGrid] instead (banner/tile) to
/// avoid duplicating them here. Every destination/condition is copied
/// unchanged from [GridMenuGrid] + [GridSettingsSection] — visuals only.
class ChipsMenuList extends StatelessWidget {
  final MyDataEntity data;

  const ChipsMenuList({super.key, required this.data});

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: BorderRadius.circular(AppRadius.lg.r),
      ),
      child: Column(
        children: [
          // Rows other features put into the profile menu (medals, badges, ...).
          // The invitation row is drawn by the quick-tiles row instead. The levels row is the wealth chip.
          for (final (i, entry) in profileMenuEntries.visible().where((e) =>
                  e.placement == ProfileMenuPlacement.menu &&
                  e.id != 'invite_code' &&
                  e.id != 'levels' &&
                  e.id != 'vip' &&
                  e.id != 'mall' &&
                  e.id != 'bag' &&
                  meMenuSpot(e, MeMenuSkin.chips) != MeMenuSpot.hidden &&
                  e.visible?.call(context) != false).indexed) ...[
            if (i > 0) _divider(),
            _MenuRow(
              iconWidget: meMenuIcon(entry, MeMenuSkin.chips)(context),
              title: meMenuTitle(entry, MeMenuSkin.chips).tr(),
              onTap: () => entry.onTap(context),
              hasDot: entry.hasDot,
            ),
          ],
          _divider(),
          if (meBlockedListEntry() case final blocked?) ...[
          _MenuRow(
            icon: Icons.lock_outline,
            iconColor: ColorManager.secondaryText,
            title: blocked.titleKey.tr(),
            onTap: () => blocked.onTap(context),
          ),
          _divider(),
          ],
          _MenuRow(
            icon: Icons.info_outline,
            iconColor: ColorManager.secondaryText,
            title: StringManager.aboutUs.tr(),
            onTap: () => context.pushNamedRoute(Routes.aboutUsPage),
          ),
          _divider(),
          _MenuRow(
            icon: Icons.settings_outlined,
            iconColor: ColorManager.secondaryText,
            title: StringManager.settings.tr(),
            onTap: () => context.pushNamedRoute(Routes.settingsScreen),
          ),
        ],
      ),
    );
  }

  Widget _divider() => AppDivider(
        color: ColorManager.secondaryText.withValues(alpha: 0.15),
        indent: 56,
      );
}

class _MenuRow extends StatelessWidget {
  final IconData? icon;
  final Color? iconColor;
  final Widget? iconWidget;
  final bool hasDot;
  final String title;
  final VoidCallback onTap;

  const _MenuRow({
    this.icon,
    this.iconColor,
    this.iconWidget,
    this.hasDot = false,
    required this.title,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: MeSpace.fourteen.h),
        child: Row(
          children: [
            iconWidget ?? Icon(icon, size: 22.sp, color: iconColor),
            12.wBox,
            Expanded(
              child: Text(
                title,
                style: TextStyle(
                  color: ColorManager.textPrimary,
                  fontSize: 15.sp,
                  fontWeight: FontWeight.w500,
                ),
              ),
            ),
            if (hasDot) ...[
              Container(
                height: 8.h,
                width: 8.w,
                decoration: BoxDecoration(
                  color: AppRole.danger,
                  shape: BoxShape.circle,
                ),
              ),
              8.wBox,
            ],
            Icon(
              Icons.arrow_forward_ios,
              size: 14.sp,
              color: ColorManager.secondaryText,
            ),
          ],
        ),
      ),
    );
  }
}

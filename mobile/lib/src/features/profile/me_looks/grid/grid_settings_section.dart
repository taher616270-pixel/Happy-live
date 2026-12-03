import 'package:general/src/features/profile/me_looks/me_blocked_list.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/me_looks/me_metrics.dart';

class GridSettingsSection extends StatelessWidget {
  const GridSettingsSection({super.key});

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      decoration: ColorManager.cardDecoration(
        borderRadius: BorderRadius.circular(AppRadius.md.r),
      ),
      child: Column(
        children: [
          // Customer service (خدمة العملاء) moved to grid section next to invite friends
          // Block list (قائمة الحظر) — KEEP (not duplicate)
          if (meBlockedListEntry() case final blocked?) ...[
            _SettingsItem(
            icon: Icons.lock_outline,
            title: blocked.titleKey.tr(),
            onTap: () => blocked.onTap(context),
          ),
          _divider(),
          ],
          _SettingsItem(
            icon: Icons.info_outline,
            title: StringManager.aboutUs.tr(),
            onTap: () => context.pushNamedRoute(Routes.aboutUsPage),
          ),
          _divider(),
          _SettingsItem(
            icon: Icons.settings_outlined,
            title: StringManager.settings.tr(),
            onTap: () => context.pushNamedRoute(Routes.settingsScreen),
          ),
          // Privacy (الخصوصية/امتيازات VIP) REMOVED — duplicate of Settings > VIP Privileges
        ],
      ),
    );
  }

  Widget _divider() => AppDivider(
    color: AppRole.border,
    indent: 56,
  );
}

class _SettingsItem extends StatelessWidget {
  final IconData icon;
  final String title;
  final VoidCallback onTap;

  const _SettingsItem({
    required this.icon,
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
            Icon(
              icon,
              size: 24.sp,
              color: AppRole.textSecondary,
            ),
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
            Icon(
              Icons.arrow_forward_ios,
              size: 14.sp,
              color: AppRole.textSecondary,
            ),
          ],
        ),
      ),
    );
  }
}

import 'dart:async';

import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/core/services/auth_service.dart';
import 'package:general/src/features/setting/presentation/cache_size_text.dart';
import 'package:general/src/features/setting/presentation/settings_actions.dart';
import 'switch_account_view/bloc/log_out_bloc/log_out_bloc.dart';

part 'switch_account_view/view/widgets/setting_single_item.dart';

/// One row of the list and where it sits: rows are sorted by [order], and the delete-account and log-out rows (log-out last)
/// always close the list, whatever a feature registered.
class _SettingsRow {
  const _SettingsRow(this.order, this.title, this.icon, this.onTap,
      {this.trailing, this.subtitle});

  final int order;
  final String title;
  final IconData icon;
  final VoidCallback onTap;
  final Widget? trailing;
  final String? subtitle;
}

/// Base rows are spaced by [_step] so a feature entry (its `order` is added to the base row it follows) lands
/// between them: [SettingsGroup.main] entries follow the account settings row (appearance, language and notifications
/// live inside it), [SettingsGroup.secondary] ones the about row.
const int _step = 100;
const int _afterAccountSettings = 0;
const int _afterAbout = 3 * _step;

class SettingsScreen extends StatelessWidget {
  const SettingsScreen({super.key});

  List<_SettingsRow> _rows(BuildContext context) {
    final rows = <_SettingsRow>[
      _SettingsRow(0, StringManager.accountSettings.tr(),
          Icons.manage_accounts_outlined, SettingsActions.accountSettingsTap,
          subtitle: StringManager.accountSettingsSubtitle.tr()),
      _SettingsRow(_step * 2, StringManager.clearCache.tr(),
          Icons.cleaning_services_outlined,
          SettingsActions.clearCacheTap(context: context),
          trailing: const CacheSizeText()),
      _SettingsRow(_step * 3, StringManager.aboutUs.tr(),
          Icons.info_outline_rounded, SettingsActions.aboutUsTap),
      _SettingsRow(_step * 4, StringManager.privacyPolicy.tr(),
          Icons.privacy_tip_outlined, SettingsActions.privacyTap),
      for (final entry in settingsEntries.visible())
        if (entry.visible?.call(context) ?? true)
          _SettingsRow(
            (entry.group == SettingsGroup.main
                    ? _afterAccountSettings
                    : _afterAbout) +
                entry.order,
            entry.titleKey,
            Icons.tune_rounded,
            () => entry.onTap(context),
          ),
    ]..sort((a, b) => a.order.compareTo(b.order));
    return rows;
  }

  @override
  Widget build(BuildContext context) {
    final rows = _rows(context);
    final normalPage = BlocListener<LogOutBloc, BaseLogOutState>(
      bloc: di<LogOutBloc>(),
      listener: (context, state) {
        if (state is LogOutSuccess) {
          BanService.clear();
          // Close the realtime connection on logout. Best-effort.
          unawaited(RealtimeLinks.stop());
          AppToast.success(context, state.message);
          // Route through AuthService.clearToken() (the single auth-teardown
          // path) instead of deleting the Hive key directly, so the persistent
          // HTTP cache is purged on logout (defense-in-depth alongside the
          // per-user cache key). Deleting TOKEN_KEY here directly would bypass
          // DioFactory.clearHttpCache().
          AuthService().clearToken();
          navKey.currentContext?.pushNamedAndRemoveUntil(Routes.welcome);
        }
      },
      child: AppScaffold(
        title: StringManager.settings.tr(),
        body: ListView(
          children: [
            for (final row in rows)
              SettingSingleItem(
                trailing: row.trailing,
                icon: row.icon,
                title: row.title,
                subtitle: row.subtitle,
                onTap: row.onTap,
              ),
            AppSpace.xs.hBox,
            SettingSingleItem(
              icon: Icons.delete_outline_rounded,
              title: StringManager.deleteAccount.tr(),
              onTap: SettingsActions.deleteAccountTap,
            ),
            SettingSingleItem(
              isLogOut: true,
              icon: Icons.logout_rounded,
              title: StringManager.logOut.tr(),
              onTap: SettingsActions.logOutTap(context: context),
            ),
          ],
        ),
      ),
    );

    return normalPage;
  }
}

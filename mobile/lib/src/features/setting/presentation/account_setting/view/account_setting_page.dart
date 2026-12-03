import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/setting/presentation/appearance/appearance_screen.dart';
import 'package:general/src/features/setting/presentation/settings_actions.dart';

part 'widgets/account_bind_rows.dart';

/// "Account settings": everything that is the person's own, in three cards. How the account signs in (the email and number, from
/// the server), then the sign-in rows (change the password, link one more sign-in), then the preferences (appearance, language,
/// notifications). The rows of the first two are the features' own; the screen knows none of them.
class AccountSettingPage extends StatefulWidget {
  const AccountSettingPage({super.key});

  @override
  State<AccountSettingPage> createState() => _AccountSettingPageState();
}

class _AccountSettingPageState extends State<AccountSettingPage> {
  /// What the server says about how this account signs in; null until it answers.
  AccountLinks? _links;

  /// The server could not answer and there is nothing on screen to keep.
  bool _failed = false;
  late final AccountLinksSource? _source = accountLinksSources.visible().firstOrNull;

  @override
  void initState() {
    super.initState();
    _read();
  }

  /// Reads the account again; a read that fails keeps what is on screen, and shows the retry row when there is nothing yet.
  Future<void> _read() async {
    final source = _source;
    if (source == null) return;
    final links = await source.load();
    if (!mounted) return;
    setState(() {
      if (links != null) _links = links;
      _failed = _links == null;
    });
  }

  Future<void> _retry() async {
    setState(() => _failed = false);
    await _read();
  }

  /// Runs one entry and shows its message; a sign-in that was just linked reads "linked" at once, then the server is asked.
  Future<void> _run(AccountBindEntry entry) async {
    final result = await entry.bind(context);
    if (!mounted) return;
    final message = result.message;
    if (message != null && message.isNotEmpty) {
      AppToast.show(context, message, tone: result.failed ? AppToastTone.danger : AppToastTone.success);
    }
    final type = entry.type;
    if (!result.failed && !entry.isAction && type != null && _links != null && entry.isBound()) {
      setState(() => _links = _links!.withBound(type));
    } else {
      setState(() {});
    }
    await _read();
  }

  @override
  Widget build(BuildContext context) {
    final source = _source;
    final links = _links;
    final loading = source != null && links == null && !_failed;
    final identities = links == null || source == null ? const <AccountIdentityRow>[] : source.identityRows(links);
    final binds = accountBindEntries.visible();
    final bindRows = loading
        ? const <Widget>[]
        : accountBindRows(
            context,
            entries: binds,
            links: links,
            linkTitleKey: source?.linkTitleKey,
            onRun: _run,
          );
    return AppScaffold(
      title: StringManager.accountSettings.tr(),
      body: ListView(
        padding: context.paddingSymmetric(vertical: 10.h, horizontal: 10.w),
        children: [
          if (source != null && (loading || _failed || identities.isNotEmpty)) ...[
            AppSection(
              title: source.sectionTitleKey.tr(),
              children: [
                if (loading)
                  const AccountSkeletonRow()
                else if (_failed)
                  AppListRow(
                    key: const ValueKey('account_links_retry'),
                    leading: Icon(Icons.error_outline_rounded, size: AppSize.icon.w, color: AppRole.dangerText),
                    title: StringManager.someWrong.tr(),
                    subtitle: StringManager.tryAgain.tr(),
                    chevron: false,
                    onTap: _retry,
                  )
                else
                  for (final row in identities)
                    AppListRow(
                      key: ValueKey('account_identity_${row.titleKey}'),
                      icon: row.icon,
                      title: row.titleKey.tr(),
                      // the masked value reads left to right whatever the language (a number turned around is another number)
                      value: '\u202A${row.hint}\u202C',
                      chevron: false,
                    ),
              ],
            ),
            AppSpace.md.hBox,
          ],
          if (loading && binds.isNotEmpty) ...[
            const AppSection(children: [AccountSkeletonRow(), AccountSkeletonRow()]),
            AppSpace.md.hBox,
          ] else if (bindRows.isNotEmpty) ...[
            AppSection(children: bindRows),
            AppSpace.md.hBox,
          ],
          AppSection(
            title: StringManager.preferences.tr(),
            children: [
              AppListRow(
                key: const ValueKey('account_pref_appearance'),
                icon: Icons.palette_outlined,
                title: StringManager.appearance.tr(),
                value: themeChoiceLabel(AppThemeMode.choice),
                onTap: () => context.pushNamedRoute(Routes.appearance),
              ),
              AppListRow(
                key: const ValueKey('account_pref_language'),
                icon: Icons.language_rounded,
                title: StringManager.language.tr(),
                value: AppLanguage.current.nativeName,
                onTap: SettingsActions.languageTap,
              ),
              AppListRow(
                key: const ValueKey('account_pref_notifications'),
                icon: Icons.notifications_none_rounded,
                title: StringManager.notificationSettings.tr(),
                onTap: () => context.pushNamedRoute(Routes.notificationSettings),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/notification_settings/notification_settings_cubit.dart';
import 'package:general/src/core/notification_settings/notification_settings_repository.dart';

/// Settings > Notifications: a table. Each row is one kind of notification the
/// installed features send (name and description at the start) with two
/// switches side by side, under the column heads App and Mail, the first row of
/// the card. The App switch of a mandatory type is drawn on with a small lock beside it. When
/// mail is unavailable the Mail switches are off and one line under the table
/// says why.
class NotificationSettingsScreen extends StatefulWidget {
  const NotificationSettingsScreen({super.key, this.repository});

  /// Test seam; the app uses the API.
  final NotificationSettingsRepository? repository;

  @override
  State<NotificationSettingsScreen> createState() =>
      _NotificationSettingsScreenState();
}

class _NotificationSettingsScreenState
    extends State<NotificationSettingsScreen> {
  late final NotificationSettingsCubit _cubit = NotificationSettingsCubit(
    widget.repository ?? ApiNotificationSettingsRepository(),
  )..load();

  @override
  void dispose() {
    _cubit.close();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: StringManager.notificationSettings.tr(),
      body: BlocConsumer<NotificationSettingsCubit, NotificationSettingsState>(
        bloc: _cubit,
        listenWhen:
            (prev, curr) =>
                curr.failedKey != null && prev.failedKey != curr.failedKey,
        listener:
            (context, _) =>
                AppToast.error(context, StringManager.someThingWrong.tr()),
        builder: (context, state) {
          final settings = state.settings;
          return RefreshIndicatorWidget(
            onRefresh: _cubit.load,
            child: AppAsyncView(
              reqState: state.status,
              title: StringManager.nothingToSetHereYet.tr(),
              subTitle: '',
              onTap: _cubit.load,
              child: Column(
                children: [
                  Expanded(
                    child: ListView(
                      padding: EdgeInsets.all(AppSpace.lg.w),
                      children: [
                        Padding(
                          padding: EdgeInsetsDirectional.only(
                            start: AppSpace.lg.w,
                            end: AppSpace.lg.w,
                            bottom: AppSpace.lg.h,
                          ),
                          child: Text(
                            StringManager.notificationsChannelsNote.tr(),
                            style: context.bodyMedium
                                .size(13)
                                .w400
                                .colorExt(AppRole.textSecondary),
                          ),
                        ),
                        if (settings != null) ...[
                          for (final group in settings.groups) ...[
                            AppSection(
                              title: group.label,
                              children: [
                                const _ColumnHeads(),
                                for (final type in group.types)
                                  _typeRow(state, settings, type),
                              ],
                            ),
                            AppSpace.lg.hBox,
                          ],
                          _emailNote(settings),
                        ],
                      ],
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  Widget _typeRow(
    NotificationSettingsState state,
    NotificationSettings settings,
    NotificationTypeSetting type,
  ) {
    final available = settings.emailAvailable;
    final inAppBusy = state.pending.contains(
      notificationSwitchKey(type.key, NotificationChannel.inApp),
    );
    final emailBusy = state.pending.contains(
      notificationSwitchKey(type.key, NotificationChannel.email),
    );
    return Padding(
      key: ValueKey('notification_type_${type.key}'),
      padding: EdgeInsetsDirectional.symmetric(
        horizontal: AppSpace.lg.w,
        vertical: AppSpace.md.h,
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  type.label,
                  style: context.bodyMedium
                      .size(15)
                      .w500
                      .colorExt(AppRole.textPrimary),
                ),
                if (type.description.isNotEmpty) ...[
                  SizedBox(height: AppSpace.xs.h),
                  Text(
                    type.description,
                    style: context.bodyMedium
                        .size(12)
                        .w400
                        .colorExt(AppRole.textSecondary),
                  ),
                ],
              ],
            ),
          ),
          _LockSlot(
            locked: type.mandatory,
            lockKey: ValueKey('notification_${type.key}_locked'),
          ),
          _SwitchCell(
            key: ValueKey('notification_${type.key}_in_app'),
            value: type.inApp,
            // A mandatory type keeps its switch drawn as on; the tap does nothing.
            onChanged:
                type.mandatory
                    ? (_) {}
                    : inAppBusy
                    ? null
                    : (value) =>
                        _cubit.toggle(type.key, NotificationChannel.inApp, value),
          ),
          _SwitchCell(
            key: ValueKey('notification_${type.key}_email'),
            value: available && type.email,
            onChanged:
                !available || emailBusy
                    ? null
                    : (value) =>
                        _cubit.toggle(type.key, NotificationChannel.email, value),
          ),
        ],
      ),
    );
  }

  Widget _emailNote(NotificationSettings settings) {
    if (settings.emailAvailable) return const SizedBox.shrink();
    final style =
        context.bodyMedium.size(12).w400.colorExt(AppRole.textSecondary);
    // The link opens the account settings, whose "add an email" row is a feature's entry: with none installed the link would lead to a screen
    // with nowhere to add it, so the line is the plain note.
    final bool canAddEmail = accountLinksSources.visible().isNotEmpty;
    return Padding(
      padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg.w),
      child:
          !settings.emailConfigured || !canAddEmail
              ? Text(
                StringManager.notificationsEmailNotEnabled.tr(),
                key: const ValueKey('notification_email_note'),
                style: style,
              )
              : InkWell(
                key: const ValueKey('notification_add_email'),
                onTap: () => context.pushNamedRoute(Routes.accountSettingPage),
                child: Text(
                  StringManager.notificationsAddEmail.tr(),
                  style: style.colorExt(AppRole.accentText),
                ),
              ),
    );
  }
}

/// The width of one switch column (the switch is 52 wide, so at least 16 between two switches).
double get _cellWidth => 72.w;

/// The slot before the App switch: a small lock on a mandatory type, empty on the others so the
/// switches line up.
double get _lockWidth => 20.w;

/// The two column heads, the first row of the card, each centred over its switch.
class _ColumnHeads extends StatelessWidget {
  const _ColumnHeads();

  @override
  Widget build(BuildContext context) {
    Widget head(String text) => SizedBox(
      width: _cellWidth,
      child: Text(
        text.tr(),
        textAlign: TextAlign.center,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: context.bodyMedium.size(13).w600.colorExt(AppRole.textPrimary),
      ),
    );
    return Padding(
      padding: EdgeInsetsDirectional.symmetric(
        horizontal: AppSpace.lg.w,
        vertical: AppSpace.sm.h,
      ),
      child: Row(
        children: [
          const Spacer(),
          SizedBox(width: _lockWidth),
          head(StringManager.notificationsColumnApp),
          head(StringManager.notificationsColumnMail),
        ],
      ),
    );
  }
}

class _LockSlot extends StatelessWidget {
  const _LockSlot({required this.locked, required this.lockKey});

  final bool locked;
  final Key lockKey;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: _lockWidth,
    child:
        locked
            ? Icon(
              Icons.lock_outline,
              key: lockKey,
              size: 14.w,
              color: AppRole.textSecondary,
            )
            : null,
  );
}

/// One switch cell of a row.
class _SwitchCell extends StatelessWidget {
  const _SwitchCell({super.key, required this.value, required this.onChanged});

  final bool value;
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: _cellWidth,
    child: Center(child: AppSwitch(value: value, onChanged: onChanged)),
  );
}

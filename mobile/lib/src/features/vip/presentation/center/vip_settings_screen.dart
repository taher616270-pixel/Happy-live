import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/domain/entity/vip_center_entity.dart' as catalog;
import 'package:general/src/features/vip/presentation/center/vip_center_cubit.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';
import 'package:general/src/features/vip/presentation/center/vip_panel.dart';
import 'package:general/src/features/vip/vip_plural.dart';
import 'package:general/src/features/vip/vip_strings.dart';

/// VIP Settings: every privilege the installed features registered, each with its button. One the user's level has is a switch (or a plain
/// "On" when it has no button); one it has not is locked and says where it opens up ("Available in VIP 2").
class VipSettingsScreen extends StatefulWidget {
  const VipSettingsScreen({super.key});

  @override
  State<VipSettingsScreen> createState() => _VipSettingsScreenState();
}

class _VipSettingsScreenState extends State<VipSettingsScreen> {
  String _shownMessage = '';

  @override
  void initState() {
    super.initState();
    final center = di<VipCenterBloc>();
    if (center.state.requestState != RequestState.loaded) center.add(const GetVipCenterEvent());
    center.add(const GetVipBagEvent());
    di<VipCenterCubit>().loadSettings();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      showAppBar: false,
      backgroundColor: VipDark.page,
      body: BlocConsumer<VipCenterCubit, VipCenterViewState>(
        bloc: di<VipCenterCubit>(),
        listenWhen: (a, b) => b.message.isNotEmpty && b.message != _shownMessage,
        listener: (context, view) {
          _shownMessage = view.message;
          AppToast.error(context, view.message);
        },
        builder: (context, view) => BlocBuilder<VipCenterBloc, VipStates>(
          bloc: di<VipCenterBloc>(),
          builder: (context, state) {
            final data = view.settings;
            final catalog.VipCenterEntity? level = _levelOf(state, data.level);
            return VipPanel(
              backgroundUrl: data.level == null ? null : di<GetVipThemeSettingsBloc>().state.getBackgroundForVip(data.level!),
              child: Column(
                children: [
                  VipPanelHeader(title: VipStrings.vipSettings.tr()),
                  Expanded(
                    child: view.settingsState.isLoading && data.rows.isEmpty
                        ? const AppLoading()
                        : view.settingsState.isError && data.rows.isEmpty
                            ? AppErrorView(titleStyle: VipDark.emptyTitle(context), messageStyle: VipDark.emptyMessage(context), onRetry: () => di<VipCenterCubit>().loadSettings())
                            : _Content(view: view, level: level),
                  ),
                ],
              ),
            );
          },
        ),
      ),
    );
  }

  catalog.VipCenterEntity? _levelOf(VipStates state, int? number) {
    if (number == null) return null;
    for (final l in state.vip) {
      if (l.level == number) return l;
    }
    return null;
  }
}

class _Content extends StatelessWidget {
  const _Content({required this.view, required this.level});

  final VipCenterViewState view;
  final catalog.VipCenterEntity? level;

  @override
  Widget build(BuildContext context) {
    final data = view.settings;
    final AppLevelColors? colors = level == null ? null : vipTierColors(level!.colors);
    final bool member = data.level != null;
    final String name = (level?.name?.isNotEmpty ?? false) ? level!.name! : VipStrings.vipLevelName.tr(namedArgs: {'level': '${data.level ?? ''}'});
    return Column(
      children: [
        AppLevelHero(
          emblem: VipEmblem(url: level?.img1 ?? ''),
          title: member ? name : VipStrings.joinVip.tr(),
          colors: colors,
          locked: !member,
          caption: member
              ? vipPrivilegesInLevel(data.unlocked, data.total)
              : VipStrings.joinVipPitch.tr(),
        ),
        SizedBox(height: AppSpace.md.h),
        Expanded(
          child: Align(
            alignment: AlignmentDirectional.topCenter,
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
              child: DecoratedBox(
                decoration: BoxDecoration(
                  color: VipDark.card.withValues(alpha: 0.9),
                  borderRadius: BorderRadius.circular(AppRadius.lg.r),
                  border: Border.all(color: VipDark.border),
                ),
                child: ListView.builder(
                  shrinkWrap: true,
                  padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.sm.h),
                  itemCount: data.rows.length,
                  itemBuilder: (context, i) => _row(context, data.rows[i], colors, i == data.rows.length - 1),
                ),
              ),
            ),
          ),
        ),
        Padding(
          padding: EdgeInsets.symmetric(vertical: AppSpace.md.h + MediaQuery.paddingOf(context).bottom / 2),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            Icon(Icons.check_rounded, size: 14.r, color: VipDark.textSecondary),
            SizedBox(width: AppSpace.xs.w),
            Text(VipStrings.savedAutomatically.tr(), style: context.bodySmall.size(12).colorExt(VipDark.textSecondary)),
          ]),
        ),
      ],
    );
  }

  Widget _row(BuildContext context, VipSettingRow r, AppLevelColors? colors, bool last) {
    final bool locked = !r.unlocked;
    final String? where = locked
        ? VipStrings.availableInVip.tr(namedArgs: {'level': r.minLevelName.isNotEmpty ? r.minLevelName.replaceFirst(RegExp(r'^\s*VIP\s*', caseSensitive: false), '') : '${r.minLevel ?? ''}'})
        : null;
    return AppSettingRow(
      icon: Icons.workspace_premium_outlined,
      leading: vipRowLeading(r.img1, (colors ?? AppLevelColors.roles()).color),
      title: r.name,
      subtitle: r.title.isEmpty ? null : r.title,
      value: !locked && r.switchable ? r.isOn : null,
      onChanged: !locked && r.switchable && !view.switching.contains(r.type) ? (on) => di<VipCenterCubit>().switchPrivilege(r, on) : null,
      statusLabel: !locked && !r.switchable ? VipStrings.on.tr() : null,
      lockedLabel: where,
      colors: colors,
      divider: !last,
    );
  }
}

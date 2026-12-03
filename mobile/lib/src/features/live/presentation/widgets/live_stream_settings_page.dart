import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/engine/live_user_profile.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;
import 'package:general/src/features/live/engine/admins/admin_live_bloc.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';

/// The live stream's own settings page (the audio room-settings screen does not
/// apply to a live show): live-stream admins management.
///
/// Shows the current admins ("مشرفين البث المباشر") with a remove-admin action
/// on each row, and an empty state with an "أضف مشرفين الآن" CTA. Adding opens
/// [_LiveAudiencePicker] — everyone currently in the stream, paginated 10 at a
/// time on scroll, with an assign-admin icon (or remove-admin for existing
/// admins) on each row. Host-only (the engine enforces it server-side too).
class LiveStreamSettingsPage extends StatefulWidget {
  const LiveStreamSettingsPage({super.key});

  @override
  State<LiveStreamSettingsPage> createState() => _LiveStreamSettingsPageState();
}

/// The live manager's admin switch: an admin is demoted, anybody else promoted.
Future<void> toggleLiveAdmin(String id, String name, bool isAdmin) =>
    isAdmin
        ? LiveUserProfilePort.current.demote(id, name)
        : LiveUserProfilePort.current.promote(id, name);

class _LiveStreamSettingsPageState extends State<LiveStreamSettingsPage> {
  StreamModel get _room => LiveRoomData.instance.room;

  @override
  void initState() {
    super.initState();
    _refresh();
  }

  void _refresh() {
    di<AdminLiveBloc>().add(GetAdminsEvent(
      ownerId: _room.ownerId.toString(),
      roomId: _room.streamId.toString(),
    ));
  }

  Future<void> _openAudiencePicker() async {
    await showAppBottomSheet<void>(
      context,
      bare: true,
      child: const _LiveAudiencePicker(),
    );
    if (mounted) _refresh();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      // a plain page on the theme's page tone (not over the video): the header is the theme's, like every inner page
      title: LiveStrings.liveManager,
      actions: [
        AppIconButton(
          onPressed: _openAudiencePicker,
          icon: Icons.person_add_alt_1_outlined,
          // on the theme's header the icon wears the header's ink (the page ink would be dark on a dark band under a light theme)
          color: PageHeaderPaint.of(ColorManager.palette.isDark ? Brightness.dark : Brightness.light)?.ink ?? AppRole.onBar,
          semanticLabel: LiveStrings.addAdminsNow.tr(),
        ),
      ],
      body: BlocBuilder<AdminLiveBloc, AdminLiveStates>(
        bloc: di<AdminLiveBloc>(),
        buildWhen: (prev, curr) =>
            prev.adminsReqState != curr.adminsReqState ||
            prev.admins != curr.admins,
        builder: (context, state) {
          if (state.adminsReqState == RequestState.loading) {
            return AppLoading(color: AppRole.accent);
          }
          if (state.admins.isEmpty) {
            return _emptyState(context);
          }
          return RefreshIndicatorWidget(
            color: AppRole.accent,
            onRefresh: () async => _refresh(),
            child: ListView.separated(
              padding: context.paddingZero(),
              itemCount: state.admins.length,
              separatorBuilder: (_, __) => Container(
                color: AppRole.textSecondary.withValues(alpha: 0.1),
                height: 1.h,
                width: ScreenUtil().screenWidth,
              ),
              itemBuilder: (context, index) {
                final admin = state.admins[index];
                return _PersonRow(
                  leading: UserImage(
                    image: admin.profile?.image ?? '',
                    imageSize: 44.h,
                    displayName: admin.name ?? '',
                  ),
                  title: Text(
                    admin.name ?? '',
                    style: context.bodyMedium.bold
                        .colorExt(AppRole.textPrimary),
                  ),
                  subtitle: PublicIdView(value: admin.shownId, copyable: false, mainAxisAlignment: MainAxisAlignment.start, textStyle: context.bodySmall.colorExt(AppRole.textSecondary)),
                  trailing: AppIconButton(
                    semanticLabel: LiveStrings.removeAdmin.tr(),
                    icon: Icons.person_remove_alt_1_outlined,
                    color: AppRole.danger,
                    onPressed: () async {
                      await LiveUserProfilePort.current.demote(
                        admin.id.toString(),
                        admin.name ?? '',
                      );
                      _refresh();
                    },
                  ),
                );
              },
            ),
          );
        },
      ),
    );
  }

  Widget _emptyState(BuildContext context) {
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.admin_panel_settings_outlined,
              size: 64.sp, color: AppRole.textSecondary),
          AppSpace.md.hBox,
          Text(
            LiveStrings.noAdminsLive.tr(),
            style: context.bodyLarge.bold.colorExt(AppRole.textPrimary),
          ),
          AppSpace.xl.hBox,
          AppButton.styled(
            onPressed: _openAudiencePicker,
            title: Text(
              LiveStrings.addAdminsNow.tr(),
              style: context.bodyMedium.colorExt(AppRole.onAccent),
            ),
            backgroundColor: AppRole.accent,
            width: 200.w,
            height: 44.h,
            radius: 22,
          ),
        ],
      ),
    );
  }
}

/// Everyone currently in the stream (live participants minus the host), 10 rows
/// per page loaded as the list scrolls. Each row carries an assign-admin icon —
/// or a remove-admin icon when the user is already an admin.
class _LiveAudiencePicker extends StatefulWidget {
  const _LiveAudiencePicker();

  @override
  State<_LiveAudiencePicker> createState() => _LiveAudiencePickerState();
}

class _LiveAudiencePickerState extends State<_LiveAudiencePicker> {
  static const int _pageSize = 10;
  int _visible = _pageSize;

  /// Ids being promoted/demoted right now (row shows a spinner instead of the
  /// action icon so double taps can't fire twice).
  final Set<String> _busy = {};

  bool _onScroll(ScrollNotification notification, int total) {
    if (notification.metrics.pixels >=
            notification.metrics.maxScrollExtent - 80 &&
        _visible < total) {
      setState(() {
        _visible = (_visible + _pageSize).clamp(0, total);
      });
    }
    return false;
  }

  Future<void> _toggleAdmin(live.UTDParticipant p, bool isAdmin) async {
    setState(() => _busy.add(p.id));
    try {
      await toggleLiveAdmin(p.id, p.name, isAdmin);
    } finally {
      if (mounted) setState(() => _busy.remove(p.id));
    }
  }

  @override
  Widget build(BuildContext context) {
    final room = LiveRoomData.instance.room;
    final hostId = room.ownerId?.toString();
    final participants =
        LiveRoomData.instance.liveController?.participants ??
            const <live.UTDParticipant>[];
    final audience =
        participants.where((p) => p.id != hostId).toList(growable: false);

    return Container(
      height: MediaQuery.of(context).size.height * 0.7,
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.lg.r)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          AppSpace.lg.hBox,
          Padding(
            padding: context.paddingSymmetric(horizontal: AppSpace.lg),
            child: Text(
              LiveStrings.liveAudienceNow.tr(),
              style: context.bodyLarge.bold.colorExt(AppRole.textPrimary),
            ),
          ),
          AppSpace.md.hBox,
          Expanded(
            child: audience.isEmpty
                ? Center(
                    child: Text(
                      LiveStrings.noUsers.tr(),
                      style: context.bodyMedium.colorExt(AppRole.textSecondary),
                    ),
                  )
                : NotificationListener<ScrollNotification>(
                    onNotification: (n) => _onScroll(n, audience.length),
                    // Re-render rows when a role change lands (optimistic local
                    // update or the broadcast `_role_change`).
                    child: ValueListenableBuilder<int>(
                      valueListenable: LiveEngineSession.instance.roleVersion,
                      builder: (context, _, __) => ListView.separated(
                        itemCount: _visible.clamp(0, audience.length),
                        separatorBuilder: (_, __) => Container(
                          color: AppRole.textSecondary.withValues(alpha: 0.1),
                          height: 1.h,
                        ),
                        itemBuilder: (context, index) {
                          final p = audience[index];
                          final isAdmin =
                              LiveEngineSession.instance.adminsInRoom.containsKey(p.id);
                          final busy = _busy.contains(p.id);
                          return _PersonRow(
                            leading: UserImage(
                              image: p.attributes['avatar'] ?? '',
                              imageSize: 44.h,
                              displayName: p.name,
                            ),
                            title: Text(
                              p.name,
                              style: context.bodyMedium.bold
                                  .colorExt(AppRole.textPrimary),
                            ),
                            trailing: busy
                                ? AppLoading(color: AppRole.accent, size: 22)
                                : AppIconButton(
                                    semanticLabel: (isAdmin
                                            ? LiveStrings.removeAdmin
                                            : LiveStrings.addAdmin)
                                        .tr(),
                                    icon: isAdmin
                                        ? Icons.person_remove_alt_1_outlined
                                        : Icons.person_add_alt_1_outlined,
                                    color: isAdmin
                                        ? AppRole.danger
                                        : AppRole.accent,
                                    onPressed: () =>
                                        _toggleAdmin(p, isAdmin),
                                  ),
                          );
                        },
                      ),
                    ),
                  ),
          ),
        ],
      ),
    );
  }
}

/// One person of the admin lists: avatar, name (and an id line), and one action at the end.
class _PersonRow extends StatelessWidget {
  const _PersonRow({required this.leading, required this.title, this.subtitle, this.trailing});

  final Widget leading;
  final Widget title;
  final Widget? subtitle;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
      child: Row(
        children: [
          leading,
          AppSpace.md.wBox,
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [title, if (subtitle != null) subtitle!],
            ),
          ),
          if (trailing != null) trailing!,
        ],
      ),
    );
  }
}

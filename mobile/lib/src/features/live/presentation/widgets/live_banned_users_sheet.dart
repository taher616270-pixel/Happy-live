import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/data/live_room_api.dart';
import 'package:general/src/features/live/engine/live_admin_permissions.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/presentation/profile/live_ban_helper.dart';
import 'package:general/src/components/utd_stream/live_session.dart' show LiveSessions;
import 'live_control_button.dart';

/// The people banned from this broadcast. The owner, or an admin with ban_users, lifts any of them at any time; a banned person cannot enter until then.
/// The list is our server's (`GET live/streams/{id}/bans`), so is the lifting (`DELETE live/streams/{id}/bans/{user}`).
class LiveBannedUsersSheet {
  const LiveBannedUsersSheet._();

  static Future<void> show(BuildContext context) => showAppBottomSheet<void>(
        context,
        bare: true,
        child: const LiveBannedUsersBody(),
      );
}

/// The «Banned users» button of the more sheet: there for the host and for an admin with ban_users, for nobody else.
class LiveBannedUsersEntry extends StatelessWidget {
  const LiveBannedUsersEntry({super.key, required this.isHost, required this.onOpen, this.canBan});

  final bool isHost;
  final VoidCallback onOpen;

  /// Whether the local user holds ban_users; the live admin powers when null.
  final bool Function()? canBan;

  @override
  Widget build(BuildContext context) {
    final allowed = isHost || (canBan ?? () => LiveAdminPermissions.iCan(LiveAdminPermissions.banUsers))();
    if (!allowed) return const SizedBox.shrink();
    return LiveControlButton(icon: Icons.block, label: LiveStrings.bannedUsers.tr(), onTap: onOpen);
  }
}

class LiveBannedUsersBody extends StatefulWidget {
  const LiveBannedUsersBody({super.key, this.api, this.streamId, this.unban});

  /// The server calls and the stream, given by a test; the live ones when null.
  final LiveRoomApi? api;
  final String? streamId;
  final Future<bool> Function(String userId)? unban;

  @override
  State<LiveBannedUsersBody> createState() => _LiveBannedUsersBodyState();
}

class _LiveBannedUsersBodyState extends State<LiveBannedUsersBody> {
  late Future<List<LiveBannedUser>> _list = _load();

  String? get _streamId => widget.streamId ?? LiveSessions.current.roomId ?? LiveRoomData.instance.roomOrNull?.streamId?.toString();

  Future<List<LiveBannedUser>> _load() async {
    final id = _streamId;
    if (id == null) return const [];
    final result = await (widget.api ?? di<LiveRoomApi>()).bans(streamId: id);
    return result.fold(
      (cause) {
        // The server's own words (not allowed, …), then an empty list.
        AppToast.failure(navKey.currentContext ?? context, cause);
        return const <LiveBannedUser>[];
      },
      (list) => list,
    );
  }

  Future<void> _lift(LiveBannedUser b) async {
    final ok = await (widget.unban ?? ((id) => applyUtdUnban(id, api: widget.api, streamId: _streamId)))(b.userId);
    if (ok && mounted) {
      final fresh = _load();
      setState(() {
        _list = fresh;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      constraints: BoxConstraints(maxHeight: 0.6.sh),
      padding: EdgeInsets.all(AppSpace.lg.w),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextWidget(LiveStrings.bannedUsers.tr(), style: context.bodyLarge.colorExt(AppRole.textPrimary)),
          AppSpace.md.hBox,
          Flexible(
            child: FutureBuilder<List<LiveBannedUser>>(
              future: _list,
              builder: (context, snap) {
                if (snap.connectionState != ConnectionState.done) {
                  return const AppLoading();
                }
                final list = snap.data ?? const <LiveBannedUser>[];
                if (list.isEmpty) {
                  return Padding(
                    padding: EdgeInsets.all(AppSpace.lg.w),
                    child: TextWidget(LiveStrings.noBannedUsers.tr(), style: context.bodyMedium.colorExt(AppRole.textSecondary)),
                  );
                }
                return ListView.builder(
                  shrinkWrap: true,
                  itemCount: list.length,
                  itemBuilder: (context, i) {
                    final b = list[i];
                    return AppListRow(
                      title: b.name ?? b.userId,
                      chevron: false,
                      trailing: AppButton(
                        label: LiveStrings.unban.tr(),
                        variant: AppButtonVariant.secondary,
                        size: AppButtonSize.xs,
                        expand: false,
                        onPressed: () => _lift(b),
                      ),
                    );
                  },
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

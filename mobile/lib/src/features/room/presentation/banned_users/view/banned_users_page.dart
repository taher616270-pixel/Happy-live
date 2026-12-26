import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_colors.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/room_end_points.dart';
import 'package:general/src/features/room/presentation/engine_state/room_ban_notice.dart';

/// Host/admin screen listing the users banned/kicked from the room — read
/// straight from the UTD-Stream kit (`controller.listBans()`), the single source
/// of truth for moderation. Unban hits `controller.unbanUser()`.
class BannedUsersPage extends StatefulWidget {
  const BannedUsersPage({super.key});

  @override
  State<BannedUsersPage> createState() => _BannedUsersPageState();
}

class _BannedUsersPageState extends State<BannedUsersPage> {
  final List<UTDBannedUser> _items = [];
  final List<Map<String, dynamic>> _agoraItems = [];
  bool get _agora =>
      AgoraConfig.isConfigured && AgoraRoomController.instance.isActive;
  bool _loading = true;
  bool _error = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (AgoraConfig.isConfigured && AgoraRoomController.instance.isActive) {
      if (mounted) {
        setState(() {
          _loading = true;
          _error = false;
        });
      }
      final bans = await AgoraRoomController.instance.listBans();
      if (!mounted) return;
      setState(() {
        _agoraItems
          ..clear()
          ..addAll(bans);
        _loading = false;
      });
      return;
    }
    final controller = RoomData.instance.utdController;
    if (controller == null) {
      if (mounted) {
        setState(() {
          _loading = false;
          _error = true;
        });
      }
      return;
    }
    if (mounted) {
      setState(() {
        _loading = true;
        _error = false;
      });
    }
    final result = await controller.listBans(page: 1, perPage: 100);
    if (!mounted) return;
    if (result == null) {
      setState(() {
        _loading = false;
        _error = true;
      });
      return;
    }
    // Only the bans that apply to THIS room (room-scoped) or globally.
    final roomName = RoomData.instance.room.id?.toString();
    setState(() {
      _items
        ..clear()
        ..addAll(result.data.where(
            (b) => b.isGlobal || b.roomName == roomName));
      _loading = false;
    });
  }

  Future<void> _unbanAgora(Map<String, dynamic> user) async {
    AppToast.show(context, '', tone: AppToastTone.success, loading: true);
    final ok = await AgoraRoomController.instance
        .unbanUser(user['user_id']?.toString() ?? '');
    if (!mounted) return;
    if (ok) {
      setState(() => _agoraItems.remove(user));
      AppToast.success(context, RoomStrings.userUnbanned.tr());
    } else {
      AppToast.error(context, StringManager.somethingWrong.tr());
    }
  }

  Future<void> _unban(UTDBannedUser user) async {
    final controller = RoomData.instance.utdController;
    if (controller == null) return;
    AppToast.show(context, '', tone: AppToastTone.success, loading: true);
    final ok = await controller.unbanUser(
      user.identity,
      global: user.isGlobal,
      roomName: user.roomName,
    );
    if (!mounted) return;
    // The room's own block list (it refuses a token while a row of the person stands) is lifted too; a person only the engine knew is answered 400 there, which is fine.
    if (ok) await _liftRoomList(user);
    if (!mounted) return;
    if (ok) {
      setState(() => _items.removeWhere((b) => b.id == user.id));
      AppToast.success(context, RoomStrings.userUnbanned.tr());
    } else {
      AppToast.error(context, StringManager.somethingWrong.tr());
    }
  }

  Future<void> _liftRoomList(UTDBannedUser user) async {
    final roomId = RoomData.instance.room.id;
    final userId = int.tryParse(user.identity);
    if (roomId == null || userId == null || user.isGlobal) return;
    // the engine side is lifted already; a list with no row of him, or a server that cannot be reached, leaves nothing to undo
    await ApiClient().post(RoomEndPoints.removeBlock, data: {'room_id': roomId, 'user_id': userId});
  }

  @override
  Widget build(BuildContext context) {
    // A compact, opaque bottom dialog (NOT a full-screen Scaffold) — matches the
    // other room dialogs and stops the room showing through behind it.
    return Container(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.sizeOf(context).height * 0.55,
      ),
      decoration: RoomColors.roomSheetDecoration(radius: 16.r),
      padding: context.paddingOnly(start: 15, end: 15, top: 12, bottom: 12),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          // Grab handle + title
          Container(
            width: 40.w,
            height: 4.h,
            decoration: BoxDecoration(
              color: PinnedColors.sheetTextSecondary.withValues(alpha: 0.5),
              borderRadius: BorderRadius.circular(AppRadius.sm.r),
            ),
          ),
          AppSpace.md.hBox,
          TextWidget(
            RoomStrings.bannedUsers.tr(),
            style: context.bodyLarge.bold.colorExt(RoomColors.roomSheetText),
          ),
          AppSpace.md.hBox,
          Flexible(
            child: RefreshIndicatorWidget(
              color: PinnedColors.gold,
              onRefresh: _load,
              child: _buildContent(context),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildContent(BuildContext context) {
    if (_loading) {
      return Padding(
        padding: EdgeInsets.symmetric(vertical: AppSpace.xxxl.h),
        child: const Center(child: AppLoading()),
      );
    }
    if (_agora ? _agoraItems.isEmpty : _items.isEmpty) {
      return ListView(
        shrinkWrap: true,
        children: [
          Padding(
            padding: EdgeInsets.symmetric(vertical: AppSpace.xxxl.h),
            child: Center(
              child: TextWidget(
                (_error
                        ? StringManager.somethingWrong
                        : RoomStrings.noBannedUsers)
                    .tr(),
                style: context.bodyLarge
                    .colorExt(PinnedColors.sheetTextSecondary),
              ),
            ),
          ),
        ],
      );
    }
    if (_agora) {
      return ListView.builder(
        shrinkWrap: true,
        itemCount: _agoraItems.length,
        itemBuilder: (context, index) {
          final user = _agoraItems[index];
          final expires = user['expires_at']?.toString();
          return Padding(
            padding: context.paddingSymmetric(vertical: 6.h),
            child: Row(
              children: [
                UserImage(
                  image: user['user_image']?.toString() ?? "",
                  displayName: user['user_name']?.toString() ??
                      user['user_id']?.toString() ??
                      "",
                  imageSize: 45.sp,
                ),
                AppSpace.md.wBox,
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      TextWidget(
                          user['user_name']?.toString() ??
                              user['user_id']?.toString() ??
                              "",
                          style: context.bodyLarge.w600
                              .colorExt(RoomColors.roomSheetText)),
                      AppSpace.xs.hBox,
                      TextWidget(
                          expires == null || expires.isEmpty
                              ? RoomStrings.permanent.tr()
                              : expires,
                          style: context.bodySmall
                              .colorExt(PinnedColors.sheetTextSecondary)),
                    ],
                  ),
                ),
                IconButton(
                  onPressed: () => _unbanAgora(user),
                  icon: const Icon(Icons.delete_outline,
                      color: ColorManager.redAccount),
                ),
              ],
            ),
          );
        },
      );
    }
    return ListView.builder(
      shrinkWrap: true,
      itemCount: _items.length,
      itemBuilder: (context, index) {
        final user = _items[index];
        return _BannedRow(user: user, onUnban: () => _unban(user));
      },
    );
  }
}

class _BannedRow extends StatelessWidget {
  final UTDBannedUser user;
  final VoidCallback onUnban;

  const _BannedRow({required this.user, required this.onUnban});

  String get _expiryLabel {
    if (user.isPermanent) return RoomStrings.permanent.tr();
    final minutes = RoomBanNotice.minutesLeft(UTDBanNotice(expiresAt: user.expiresAt), DateTime.now().toUtc());
    return '${RoomStrings.minutesLeft.tr(namedArgs: {'minutes': '$minutes'})} · ${_formatDateTime(user.expiresAt!.toLocal())}';
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(vertical: 6.h),
      child: Row(
        children: [
          UserImage(
            image: user.attributes?.avatar ?? "",
            displayName: user.name ?? user.identity,
            imageSize: 45.sp,
          ),
          AppSpace.md.wBox,
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextWidget(user.name ?? user.identity,
                    style: context.bodyLarge.w600
                        .colorExt(RoomColors.roomSheetText)),
                AppSpace.xs.hBox,
                TextWidget(_expiryLabel,
                    style: context.bodySmall
                        .colorExt(PinnedColors.sheetTextSecondary)),
              ],
            ),
          ),
          IconButton(
            onPressed: onUnban,
            icon: const Icon(Icons.delete_outline,
                color: ColorManager.redAccount),
          ),
        ],
      ),
    );
  }
}

String _formatDateTime(DateTime dt) {
  String two(int v) => v.toString().padLeft(2, '0');
  return '${dt.year}-${two(dt.month)}-${two(dt.day)} ${two(dt.hour)}:${two(dt.minute)}';
}

import 'package:general/src/features/music/music_strings.dart';
import 'package:general/src/features/music/music_assets.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/music/presentation/bloc/music_room_bloc.dart';
import 'package:general/src/features/music/presentation/view/component/music_widget.dart';
import 'package:general/src/features/music/presentation/view/music_server_page.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/presentation/component/buttons/basic_tool/basic_tool_dialog.dart';
import 'package:general/src/features/room/presentation/manager/check_admin_owner_manager/check_admin_owner_bloc.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/core/utils/permission_request.dart';
import 'package:general/src/features/room/room_params.dart';

/// The room's music, offered through the room's neutral places so the room
/// names none of it: the floating player over the room (audio and live) and
/// the "Music" tile of the tools sheet.
final RoomOverlay musicRoomOverlay = RoomOverlay(
  id: 'music',
  order: 50,
  feature: 'music',
  builder: (context, room) => MusicWidget(room: RoomData.instance.room),
);

bool _mayUseMusic(RoomSceneContext room) {
  if (room.isHost) return true;
  final myId = MyDataModel.getInstance().id.toString();
  if (!RoomData.instance.adminsInRoom.containsKey(myId)) return false;
  return RoomAdminPermissions.iCan(RoomAdminPermissions.music);
}

void _openMusic(BuildContext context, RoomSceneContext room) {
  Navigator.pop(context);
  di<CheckAdminOwnerBloc>().add(CheckAdminOwnerEvent(
    context: navKey.currentContext ?? context,
    params: CheckAdminOwnerParam(roomId: room.roomId, type: 'music'),
    callback: () async {
      await PermissionRequest.ask(Permission.audio);
      final ctx = navKey.currentState?.context;
      if (ctx == null || !ctx.mounted) return;
      Navigator.of(ctx).push(
        MaterialPageRoute(builder: (_) => const MusicServerPage()),
      );
    },
  ));
}

final RoomTool musicRoomTool = RoomTool(
  id: 'music',
  order: 30,
  feature: 'music',
  placement: RoomToolPlacement.sheet,
  needsEngine: true,
  visibleWhen: (context, room) => _mayUseMusic(room),
  builder: (context, room) {
    if (!_mayUseMusic(room)) return const SizedBox.shrink();
    return InkWell(
      onTap: () => _openMusic(context, room),
      child: BasicToolItem(
        title: MusicStrings.music.tr(),
        image: MusicAssets.musicIcon,
      ),
    );
  },
);

/// The music's side of the room's session: it is stopped when the room is left
/// for good (not on a room switch, where the room's own reset follows), and its
/// player bloc starts fresh when the room is torn down.
final RoomSessionListener musicRoomSession = RoomSessionListener(
  id: 'music',
  feature: 'music',
  onLeaveForGood: leaveMusicRoom,
  cleanup: resetMusicRoom,
);

Future<void> leaveMusicRoom() async {
  final musicBloc = di<MusicRoomBloc>();
  musicBloc.add(const DestroyMusicRoomListEvent());
  // The event above is async and may not run before the bloc is reset in the
  // room's deferred cleanup, which would orphan a still-playing AudioPlayer
  // that keeps the previous room's music going after entering a new room.
  // Silence it synchronously as a guarantee.
  try {
    musicBloc.stopUpdatingPosition();
    await musicBloc.state.audioPlayer.stop();
  } catch (_) {}
}

void resetMusicRoom() => di.resetLazySingleton<MusicRoomBloc>();

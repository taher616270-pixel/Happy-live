import 'package:general/src/features/music/music_action.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/music/presentation/bloc/music_room_bloc.dart';
import 'package:general/src/features/music/presentation/controller/music_controller.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';

/// The room's shared player as the room sees it (a late joiner catching up, the
/// DJ leaving, the saved volume), without naming the music.
class MusicMediaSync implements RoomMediaSync {
  const MusicMediaSync();

  @override
  bool get isPlaying => di<MusicRoomBloc>().isAudioActuallyPlaying;

  @override
  Map<String, dynamic>? buildSyncPayload() =>
      isPlaying ? MusicController().buildMusicSyncPayload(MusicAction.play) : null;

  /// Restores the volume the viewer last chose, unless a song is already playing.
  @override
  Future<void> applyCachedVolume() async {
    final bloc = di<MusicRoomBloc>();
    if (bloc.state.isSongPlaying) return;
    final cachedVol = await MusicController.getCachedVolume();
    bloc.add(SetVolumeRoomEvent(cachedVol));
  }

  /// The active DJ left without stopping the music (app killed, network drop):
  /// stops the player like the DJ's own stop would, and clears the lock so a new
  /// DJ can start. With the bloc already gone it only clears the lock.
  @override
  void releaseController() {
    final bloc = di<MusicRoomBloc>();
    if (!bloc.isClosed && !bloc.isDisposed) {
      bloc.add(const ApplyRemoteMusicEvent(
        action: MusicAction.kill,
        songUrl: '',
        volume: 0,
        positionMs: 0,
        controllerId: '',
      ));
    } else {
      RoomData.instance.musicControllerUserId = null;
    }
  }

  @override
  void refreshNowPlaying() {
    final bloc = di<MusicRoomBloc>();
    bloc.add(SetIndexSongPlayingRoomEvent(bloc.state.nowPlaying));
  }
}

/// A remote DJ's control action or a late-joiner sync, applied to the local
/// player. Our own echo is ignored (no loop).
void applyRemoteMusicMessage(RoomMessage message) {
  final content = message.data;
  final controllerId = content['controller_id']?.toString() ?? '';
  Methods.printLog(
      'music received ${message.type} sub=${content['sub_action']} from dj=$controllerId');
  if (controllerId == MyDataModel.getInstance().id.toString()) return;

  final subAction = content['sub_action']?.toString() ?? '';
  MusicAction action = MusicAction.values.firstWhere(
    (a) => a.toString() == subAction,
    orElse: () => MusicAction.play,
  );
  // A targeted late-joiner sync is always a fresh play.
  if (message.type == 'playMusicForOneUser') action = MusicAction.play;

  final bloc = di<MusicRoomBloc>();
  if (bloc.isClosed || bloc.isDisposed) return;

  bloc.add(ApplyRemoteMusicEvent(
    action: action,
    songUrl: content['song_url']?.toString() ?? '',
    songName: content['song_name']?.toString() ?? '',
    volume: (content['volume'] as num?)?.toDouble() ?? 50.0,
    positionMs: (content['position'] as num?)?.toInt() ?? 0,
    controllerId: controllerId,
  ));
}

/// The legacy "stop for everyone": routed through the receiver path so the
/// listener stops without re-broadcasting a kill.
void stopRemoteMusicMessage(RoomMessage message) {
  final bloc = di<MusicRoomBloc>();
  if (bloc.isClosed || bloc.isDisposed) return;
  bloc.add(const ApplyRemoteMusicEvent(
    action: MusicAction.kill,
    songUrl: '',
    volume: 0,
    positionMs: 0,
    controllerId: '',
  ));
}

/// The shared-music messages the room's wire carries, handled by the music.
final List<RoomWireHandler> musicWireHandlers = [
  // the music is run by the owner or an admin the server named (the DJ is always one of them): a member's frame does not play a link or stop the song for the room
  const RoomWireHandler(id: 'musicSync', feature: 'music', handle: applyRemoteMusicMessage, source: FrameSource.moderator),
  const RoomWireHandler(id: 'playMusicForOneUser', feature: 'music', handle: applyRemoteMusicMessage, source: FrameSource.moderator),
  const RoomWireHandler(id: 'destroyMusic', feature: 'music', handle: stopRemoteMusicMessage, source: FrameSource.moderator),
];

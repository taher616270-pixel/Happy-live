import 'dart:io';

import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/features/music/music_keys.dart';
import 'package:general/src/features/music/music_routes.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:flutter/material.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/music/music_media_sync.dart';
import 'package:general/src/features/music/music_room_places.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/features/music/presentation/bloc/music_room_bloc.dart';
import 'package:general/src/features/music/presentation/server_bloc/delete_song/delete_song_bloc.dart';
import 'package:general/src/features/music/presentation/server_bloc/upload_song/upload_song_bloc.dart';
import 'package:general/src/features/music/presentation/view/component/music_list.dart';
import 'package:general/src/features/music/presentation/view/music_page.dart';
import 'package:get_it/get_it.dart';

/// The room's music: the shared player, the song upload and delete blocs, and
/// the two music routes. The room reaches it through the room's own places, not
/// by name, so a build without music has no player and no music button.
class MusicModule with FeatureLifecycleDefaults implements FeatureModule, HiveBoxOwner {
  @override
  List<String> get hiveBoxes => [MusicKeys.cacheBox];

  /// The music and every sound effect use audioplayers, whose Android default makes each player request exclusive
  /// audio focus (AUDIOFOCUS_GAIN), so any effect sound kicked the playing music out. Set the global default to no
  /// focus request so all players (including flutter_svga's internal one) mix instead of fighting. Android only: iOS
  /// shares one session and never had the problem, and touching it would override the call session's config.
  @override
  Future<void> onAppStart() async {
    if (kIsWeb || !Platform.isAndroid) return;
    await AudioPlayer.global.setAudioContext(
      AudioContext(
        android: const AudioContextAndroid(audioFocus: AndroidAudioFocus.none),
      ),
    );
  }

  @override
  void registerDependencies(GetIt di) {
    musicSpace.slug; // creates and registers the cache space
    registerRoomPlaces();
    RoomMediaSyncs.provide(const MusicMediaSync());
    di.registerLazySingleton<MusicRoomBloc>(() => MusicRoomBloc(),
        dispose: (bloc) => bloc.close());
    di.registerLazySingleton(
        () => UploadSongBloc(di(), di(), di(), di(), di()));
    di.registerLazySingleton(() => DeleteSongBloc(di()));
  }

  /// The room places the music offers (also called alone by the tests).
  void registerRoomPlaces() {
    roomOverlays.register(musicRoomOverlay);
    roomTools.register(musicRoomTool);
    roomSessionListeners.register(musicRoomSession);
    musicWireHandlers.forEach(roomWireHandlers.register);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case MusicRoutes.musicPage:
        final param = settings.arguments as String?;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => MusicPage(ownerId: param ?? ''),
        );
      case MusicRoutes.musicList:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const MusicListWidget(),
        );
    }
    return null;
  }
}

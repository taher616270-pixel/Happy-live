import 'package:general/src/core/base/places.dart';

/// What the room needs from a shared media player (so a member who joins
/// catches up) without naming it. Whichever feature plays media provides it.
abstract interface class RoomMediaSync {
  /// Something is actually playing right now.
  bool get isPlaying;

  /// What a late joiner needs to catch up, or null when nothing is playing.
  Map<String, dynamic>? buildSyncPayload();

  /// Applies the volume the viewer last chose.
  Future<void> applyCachedVolume();

  /// The member driving the shared player left without stopping it: stop it
  /// and free the lock so someone else can start.
  void releaseController();

  /// Re-announces the track that is playing to whoever shows it.
  void refreshNowPlaying();
}

const String roomMediaPlace = 'room.media';

/// The room's view of the shared player: `room.media`, filled by the feature that plays media. Without one nothing plays and the
/// readers answer "nothing".
abstract final class RoomMediaSyncs {
  const RoomMediaSyncs._();

  static const RoomMediaSync none = _NoMedia();

  static bool get available => Places.entries(roomMediaPlace).isNotEmpty;

  static RoomMediaSync get current => available ? const _PlaceMedia() : none;

  /// Registering again replaces it. [sync] answers through the place, so features that do not import the room read it by key.
  static void provide(RoomMediaSync sync) => Places.register(
        roomMediaPlace,
        PlaceEntry(id: 'media', feature: 'music', data: {
          'isPlaying': () => sync.isPlaying,
          'buildSyncPayload': sync.buildSyncPayload,
          'applyCachedVolume': sync.applyCachedVolume,
          'releaseController': sync.releaseController,
          'refreshNowPlaying': sync.refreshNowPlaying,
        }),
      );

  static void clear() => Places.clearPlace(roomMediaPlace);
}

class _NoMedia implements RoomMediaSync {
  const _NoMedia();

  @override
  bool get isPlaying => false;

  @override
  Map<String, dynamic>? buildSyncPayload() => null;

  @override
  Future<void> applyCachedVolume() async {}

  @override
  void releaseController() {}

  @override
  void refreshNowPlaying() {}
}

class _PlaceMedia implements RoomMediaSync {
  const _PlaceMedia();

  @override
  bool get isPlaying => Places.flag(roomMediaPlace, 'isPlaying');

  @override
  Map<String, dynamic>? buildSyncPayload() =>
      Places.read<Map<String, dynamic>? Function()>(roomMediaPlace, 'buildSyncPayload')?.call();

  @override
  Future<void> applyCachedVolume() async =>
      Places.read<Future<void> Function()>(roomMediaPlace, 'applyCachedVolume')?.call();

  @override
  void releaseController() => Places.read<void Function()>(roomMediaPlace, 'releaseController')?.call();

  @override
  void refreshNowPlaying() => Places.read<void Function()>(roomMediaPlace, 'refreshNowPlaying')?.call();
}

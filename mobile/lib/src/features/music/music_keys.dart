import 'package:general/src/core/cache/cache_space.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';

/// The music's own place in the cache: its song list lives in a box of this space.
final CacheSpace musicSpace = CacheSpace('music', maxBytes: 1 << 20)..register(feature: 'music');

/// Where the music feature keeps its own data on the phone.
abstract final class MusicKeys {
  const MusicKeys._();

  /// The saved song list (cache).
  static final String cacheBox = musicSpace.declareBox('songs');

  /// What the listener chose (repeat, the song last played, the liked songs).
  static const String prefsBox = KeysManager.USER_BOX;

  static const String cacheKey = "cache_music";
  static const String lastIndexKey = "laat_music_index";
  static const String repeatKey = "repeat_music_key";
  static const String likedIdsKey = "liked_song_ids_key";
}

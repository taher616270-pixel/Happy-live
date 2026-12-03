import 'package:general/src/core/cache/cache_space.dart';
import 'package:general/src/core/index.dart';

/// What the audio rooms and the broadcast keep on the device between runs, in one place the clear button and the
/// start-up eviction reach.
final CacheSpace streamSpace = CacheSpace('utd_stream', maxBytes: 10 << 20)..register();

/// The rooms' local cache: the box of the last room data, the box of the users seen in a room, and the last
/// broadcast title typed.
abstract final class RoomHive {
  static final String roomsBox = streamSpace.declareBox('rooms');
  /// The viewer's own choices about rooms and broadcasts (gift animation size, last broadcast title, mic state): they live in the
  /// user box, which the clear-cache button does not touch.
  static const String prefsBox = KeysManager.USER_BOX;
  static final String usersBox = streamSpace.declareBox('users');
  static const String lastLiveTitleKey = 'last_live_title';

  static Future<void> saveRoom({required Map<String, dynamic> data, required String id}) =>
      HiveManager().saveData<Map<String, dynamic>>(roomsBox, id, data);

  static Map<String, dynamic> fetchRoom({required String id}) {
    final rawData = HiveManager().getData<Map>(roomsBox, id);
    if (rawData == null) return {};
    return rawData.map((key, value) => MapEntry(key.toString(), value));
  }
}

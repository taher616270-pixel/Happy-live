import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/share/open_shared_room.dart';

/// The unprefixed envelope `{"type": "room", "path": "room", "id": "<roomId>"}`.
///
/// Every room/live share sent to WhatsApp and other apps since 2025-12 carried
/// this envelope (`shareRoomLink` built it with the share-link builder), yet no
/// handler claimed `path == "room"` — core only opens the `room_<...>` form —
/// so tapping such a link opened the app and then did nothing (#252). New
/// shares use the `room_` form again; this handler keeps the links already out
/// in chats working.
class RoomDeepLinkHandler implements DeepLinkHandler {
  const RoomDeepLinkHandler();

  /// The room id an envelope link points at, or null when it is not a room
  /// link. Must not throw — `canHandle` is asked for every link.
  static String? roomIdOf(DeepLink link) {
    final envelope = link.envelope;
    if (envelope == null || envelope['path'] != 'room') return null;
    final id = envelope['id']?.toString().trim() ?? '';
    return int.tryParse(id) == null ? null : id;
  }

  @override
  bool canHandle(DeepLink link) => roomIdOf(link) != null;

  @override
  Future<void> handle(BuildContext context, DeepLink link) =>
      openSharedRoomFromChat(roomIdOf(link)!);
}

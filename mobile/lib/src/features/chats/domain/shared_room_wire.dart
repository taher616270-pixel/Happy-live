import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';

/// The shared-room kind a sync row or a live payload names: the kind's own block (`group`, `channel`) carries its id, name and image.
/// A one-to-one room has no kind.
abstract final class SharedRoomWire {
  static const Map<String, RoomType> _byName = {
    'group': RoomType.group,
    'channel': RoomType.channel,
  };

  static RoomType? kindOf(Map<String, dynamic> json) {
    final named = _byName[json['type']?.toString()];
    if (named != null) return named;
    for (final entry in _byName.entries) {
      if (json[entry.key] is Map) return entry.value;
    }
    final flag = json['is_group'];
    final legacy = flag == true || flag?.toString() == 'true' || flag?.toString() == '1';
    return legacy ? RoomType.group : null;
  }

  static Map<String, dynamic>? blockOf(Map<String, dynamic> json, RoomType? kind) {
    if (kind == null) return null;
    final block = json[kind.name];
    return block is Map ? Map<String, dynamic>.from(block) : null;
  }
}

import 'package:general/src/features/room_emoji/domain/entities/emoji_entity.dart';
import 'package:general/src/features/room_emoji/data/model/emoji_model.dart';

/// JSON snapshots for the on-device "Most Used" store. Keys mirror
/// [EmojiModel.fromJson] so entries round-trip through the model
/// without a second parser.
extension EmojiMostUsedSnapshot on EmojiEntity {
  Map<String, dynamic> toMostUsedJson() => {
        'user_id': userId,
        'emoji': emoji,
        'id': id,
        'name': name,
        'pid': pid,
        'sort': sort,
        't_length': tLength,
        'type': type,
      };
}

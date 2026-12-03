import 'package:general/src/core/index.dart';
import 'package:general/src/features/room_emoji/data/model/emoji_model.dart';
import 'package:general/src/features/room_emoji/data/model/reaction_model.dart';

abstract class RoomEmojiRepository {
  ResultFuture<BaseResponse<List<EmojiModel>>> fetchEmoji(String categoryId);
  ResultFuture<BaseResponse<List<ReactionModel>>> fetchEmojisCategory();
}

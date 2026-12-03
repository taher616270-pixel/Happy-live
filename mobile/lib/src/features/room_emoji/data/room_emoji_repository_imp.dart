import 'package:general/src/core/index.dart';
import 'package:general/src/features/room_emoji/data/model/emoji_model.dart';
import 'package:general/src/features/room_emoji/data/model/reaction_model.dart';
import 'package:general/src/features/room_emoji/data/room_emoji_remote_data_source.dart';
import 'package:general/src/features/room_emoji/domain/room_emoji_repository.dart';

class RoomEmojiRepositoryImp implements RoomEmojiRepository {
  final RoomEmojiRemoteDataSource _remote;

  RoomEmojiRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<List<EmojiModel>>> fetchEmoji(categoryId) {
    return execute<BaseResponse<List<EmojiModel>>>(
        () => _remote.fetchEmoji(categoryId));
  }

  @override
  ResultFuture<BaseResponse<List<ReactionModel>>> fetchEmojisCategory() {
    return execute<BaseResponse<List<ReactionModel>>>(
        () => _remote.fetchEmojisCategory());
  }
}

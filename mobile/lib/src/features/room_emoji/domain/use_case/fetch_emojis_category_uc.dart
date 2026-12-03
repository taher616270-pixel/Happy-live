import 'package:general/src/features/room_emoji/data/model/reaction_model.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room_emoji/domain/room_emoji_repository.dart';
import 'package:general/src/core/index.dart';

class FetchEmojisCategoryUc
    extends UseCaseWithoutParams<BaseResponse<List<ReactionModel>>> {
  final RoomEmojiRepository _repo;

  const FetchEmojisCategoryUc(this._repo);

  @override
  ResultFuture<BaseResponse<List<ReactionModel>>> call() async {
    final result = await _repo.fetchEmojisCategory();
    return result;
  }
}

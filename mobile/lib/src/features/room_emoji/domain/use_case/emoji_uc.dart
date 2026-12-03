import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room_emoji/domain/room_emoji_repository.dart';
import 'package:general/src/features/room_emoji/data/model/emoji_model.dart';

class EmojiUC extends UseCaseWithParams<BaseResponse<List<EmojiModel>> , String> {
  final RoomEmojiRepository _repo;
  const EmojiUC(this._repo);

  @override
  ResultFuture<BaseResponse<List<EmojiModel>>> call(param) async {
    return await _repo.fetchEmoji(param);
  }
}

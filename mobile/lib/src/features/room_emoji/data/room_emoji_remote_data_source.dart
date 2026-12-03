import 'package:general/src/features/room_emoji/room_emoji_end_points.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room_emoji/data/model/emoji_model.dart';
import 'package:general/src/features/room_emoji/data/model/reaction_model.dart';

/// The emoji catalogue calls (the categories and the emojis of one).
class RoomEmojiRemoteDataSource {
  final DioFactory _dio;

  RoomEmojiRemoteDataSource(this._dio);

  Future<BaseResponse<List<EmojiModel>>> fetchEmoji(categoryId) async {
    final response = await _dio.get(
      RoomEmojiEndPoints.getEmojie(categoryId),
    );

    final usersList = BaseResponse<List<EmojiModel>>.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => EmojiModel.fromJson(element))
          .toList(),
    );

    return Future.value(usersList);
  }

  Future<BaseResponse<List<ReactionModel>>> fetchEmojisCategory() async {
    final response = await _dio.get(RoomEmojiEndPoints.emojisCategory);
    return BaseResponse<List<ReactionModel>>.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => ReactionModel.fromJson(element))
          .toList(),
    );
  }
}

import 'package:general/src/features/levels/levels_end_points.dart';
import 'package:general/src/features/levels/data/user_levels_model.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/levels/data/level_model.dart';
import 'package:general/src/features/levels/data/levels_badges_model.dart';

/// The levels feature's own calls to the server (moved out of the profile
/// repository, which only the levels use cases read these through).
abstract class LevelsRepository {
  ResultFuture<BaseResponse<LevelModel>> getMyLevelsData();
  ResultFuture<BaseResponse<BadgesModel>> levelsBadges();
  ResultFuture<BaseResponse<UserLevelsModel>> userLevels();

  /// The three level pictures of each user of a screen, in one call (the identity row): `userId -> {sender_img, receiver_img, charge_img}`.
  Future<Map<String, Map<String, Object?>>> levelPictures(List<String> userIds);
}

class LevelsRepositoryImp extends LevelsRepository {
  LevelsRepositoryImp({required this.dioFactory});

  final DioFactory dioFactory;

  @override
  ResultFuture<BaseResponse<LevelModel>> getMyLevelsData() {
    return execute<BaseResponse<LevelModel>>(() async {
      final response = await dioFactory.get(LevelsEndPoints.getMyLevelData);
      return BaseResponse.fromJson(
        response.data,
        fromJsonT: (json) => LevelModel.fromJson(response.data['data']),
      );
    });
  }

  @override
  ResultFuture<BaseResponse<BadgesModel>> levelsBadges() {
    return execute<BaseResponse<BadgesModel>>(() async {
      final response = await dioFactory.get(LevelsEndPoints.levelBadges);
      return BaseResponse.fromJson(
        response.data,
        fromJsonT: (json) => BadgesModel.fromJson(json),
      );
    });
  }

  @override
  ResultFuture<BaseResponse<UserLevelsModel>> userLevels() {
    return execute<BaseResponse<UserLevelsModel>>(() async {
      final response = await dioFactory.get(LevelsEndPoints.userLevels);
      return BaseResponse.fromJson(
        response.data,
        fromJsonT: (json) => UserLevelsModel.fromJson(response.data['data']),
      );
    });
  }

  @override
  Future<Map<String, Map<String, Object?>>> levelPictures(List<String> userIds) async {
    final response = await dioFactory.get(
      LevelsEndPoints.levelIdentity,
      queryParameters: {'user_ids[]': userIds},
    );
    final data = response.data is Map ? (response.data as Map)['data'] : null;
    if (data is! Map) {
      return const {};
    }
    final out = <String, Map<String, Object?>>{};
    data.forEach((id, value) {
      if (value is Map) {
        out['$id'] = {for (final e in value.entries) '${e.key}': e.value};
      }
    });
    return out;
  }
}

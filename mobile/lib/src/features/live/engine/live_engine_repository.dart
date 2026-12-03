import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/engine/models/extra_profile_data_model.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/index.dart';

/// The two calls the broadcast's engine makes on the server: entering a
/// broadcast and reading people's details (the mention list).
abstract interface class LiveEngineRepository {
  ResultFuture<BaseResponse<StreamModel>> enterLive(String streamId);

  ResultFuture<BaseResponse<List<UserEntity>>> fetchUsersData({
    required List<String> userIds,
  });

  ResultFuture<BaseResponse<ExtraProfileDataModel>> fetchExtraProfileData(
      String userId);
}

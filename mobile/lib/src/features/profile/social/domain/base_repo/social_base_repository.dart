import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/profile/social/domain/fff_parameter.dart';

abstract class SocialBaseRepository {
  ResultFuture<BaseResponse<List<UserModel>>> getFriendsOrFollowers(
    FFFParameter fffParameter,
  );

  ResultFuture<BaseResponse<String>> makeFollow({String userId});

  ResultFuture<BaseResponse<String>> makeUnFollow({String userId});

  ResultFuture<String> block({required String userId});

  ResultFuture<String> unblock({required String userId});

  ResultFuture<List<UserModel>> blocked();

  ResultFuture<bool> isBlocked({required String userId});

  ResultFuture<BaseResponse<List<UserModel>>> getVisitors({FFFParameter? page});
}

import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/profile/social/data/data_source/social_remote_data_source.dart';
import 'package:general/src/features/profile/social/domain/base_repo/social_base_repository.dart';
import 'package:general/src/features/profile/social/domain/fff_parameter.dart';

class SocialRepositoryImp extends SocialBaseRepository {
  final SocialRemoteDataSource remoteDataSource;

  SocialRepositoryImp({required this.remoteDataSource});

  @override
  ResultFuture<BaseResponse<List<UserModel>>> getFriendsOrFollowers(
      FFFParameter fffParameter) {
    return execute<BaseResponse<List<UserModel>>>(
        () => remoteDataSource.getFriendsOrFollowers(fffParameter));
  }

  @override
  ResultFuture<BaseResponse<String>> makeFollow({String? userId}) {
    return execute<BaseResponse<String>>(
        () => remoteDataSource.follow(userId: userId!));
  }

  @override
  ResultFuture<BaseResponse<String>> makeUnFollow({String? userId}) {
    return execute<BaseResponse<String>>(
        () => remoteDataSource.unFollow(userId: userId!));
  }

  @override
  ResultFuture<String> block({required String userId}) {
    return execute<String>(() => remoteDataSource.block(userId: userId));
  }

  @override
  ResultFuture<String> unblock({required String userId}) {
    return execute<String>(() => remoteDataSource.unblock(userId: userId));
  }

  @override
  ResultFuture<List<UserModel>> blocked() {
    return execute<List<UserModel>>(() => remoteDataSource.blocked());
  }

  @override
  ResultFuture<bool> isBlocked({required String userId}) {
    return execute<bool>(() => remoteDataSource.isBlocked(userId: userId));
  }

  @override
  ResultFuture<BaseResponse<List<UserModel>>> getVisitors(
      {FFFParameter? page}) {
    return execute<BaseResponse<List<UserModel>>>(
      () => remoteDataSource.getVisitors(page: page),
    );
  }
}

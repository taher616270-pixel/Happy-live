import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/base/base_use_case.dart';
import 'package:general/src/features/profile/social/domain/base_repo/social_base_repository.dart';

class MakeFollowUseCase extends UseCaseWithParams<BaseResponse<String>, String> {
  final SocialBaseRepository socialBaseRepository;

  MakeFollowUseCase({required this.socialBaseRepository});

  @override
  ResultFuture<BaseResponse<String>> call(String params) async {
    final result = await socialBaseRepository.makeFollow(userId: params);
    return result;
  }
}

class MakeUnFollowUseCase
    extends UseCaseWithParams<BaseResponse<String>, String> {
  final SocialBaseRepository socialBaseRepository;

  MakeUnFollowUseCase({required this.socialBaseRepository});

  @override
  ResultFuture<BaseResponse<String>> call(String params) async {
    final result = await socialBaseRepository.makeUnFollow(userId: params);
    return result;
  }
}

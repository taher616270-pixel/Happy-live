import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/data/model/user_intro_model.dart';
import 'package:general/src/features/mall/domain/repository/bag_repository.dart';


class GetUserIntroUseCase extends UseCaseWithParams<BaseResponse<List<UserIntroModel>>,String> {
  BaseBagRepository baseRepositoryProfile;
  GetUserIntroUseCase({required this.baseRepositoryProfile});

  @override
  ResultFuture<BaseResponse<List<UserIntroModel>>> call(String params)async {
    final result = await baseRepositoryProfile.getUserIntro(userId: params);
    return result ;
  }
}
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/base/base_use_case.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/profile/social/domain/base_repo/social_base_repository.dart';
import 'package:general/src/features/profile/social/domain/fff_parameter.dart';

class GetVisitorsUc
    extends UseCaseWithParams<BaseResponse<List<UserModel>>, FFFParameter> {
  final SocialBaseRepository socialBaseRepository;

  const GetVisitorsUc({required this.socialBaseRepository});

  @override
  ResultFuture<BaseResponse<List<UserModel>>> call(FFFParameter? params) async {
    return await socialBaseRepository.getVisitors(page: params);
  }
}

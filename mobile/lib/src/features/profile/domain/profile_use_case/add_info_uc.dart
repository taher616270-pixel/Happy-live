import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/domain/entities/profile_params.dart';
import 'package:general/src/features/profile/domain/profile_base_repository/profile_base_repository.dart';

/// The one call the sign-up screen and the edit screens make: `profile/update`.
class ProfileAddInfoUc extends UseCaseWithParams<BaseResponse<MyDataModel>, ProfileInfoParams> {
  final ProfileBaseRepository _repo;

  const ProfileAddInfoUc(this._repo);

  @override
  ResultFuture<BaseResponse<MyDataModel>> call(params) => _repo.addInfo(params: params);
}

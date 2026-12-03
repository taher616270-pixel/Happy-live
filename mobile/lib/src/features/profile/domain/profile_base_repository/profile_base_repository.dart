import 'package:general/src/features/profile/domain/entities/profile_params.dart';
import 'package:general/src/features/profile/profile.dart';
import '../../../../core/index.dart';

abstract class ProfileBaseRepository {
  ResultFuture<BaseResponse<String>> replaceCoverImage({required ReplaceCoverImageParametersUC params});
  ResultFuture<BaseResponse<MyDataModel>> addInfo({required ProfileInfoParams params});
}

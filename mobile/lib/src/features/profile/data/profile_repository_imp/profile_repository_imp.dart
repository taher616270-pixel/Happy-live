import 'package:general/src/features/profile/profile.dart';
import '../../../../core/index.dart';

class ProfileRepositoryImp extends ProfileBaseRepository {
  final BaseProfileRemotelyDataSource remotelyDataSource;

  ProfileRepositoryImp({required this.remotelyDataSource});












  @override
  ResultFuture<BaseResponse<String>> replaceCoverImage({required ReplaceCoverImageParametersUC params}) {
    return execute<BaseResponse<String>>(() => remotelyDataSource.replaceCoverImage(params: params));
  }

  @override
  ResultFuture<BaseResponse<MyDataModel>> addInfo({required ProfileInfoParams params}) {
    return execute<BaseResponse<MyDataModel>>(() => remotelyDataSource.addInfo(params: params));
  }
}

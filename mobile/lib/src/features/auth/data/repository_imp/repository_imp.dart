import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/auth/data/model/colors_model.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';

class AuthenticationRepositoryImp extends BaseAuthenticationRepository {
  final BaseAuthenticationRemoteDataSource _remote;

  AuthenticationRepositoryImp(this._remote);

  @override
  ResultFuture<ConfigModel> configApp(ConfigModelBody param) {
    return execute<ConfigModel>(() => _remote.getConfigApp(param));
  }

  @override

  @override

  @override
  ResultFuture<BaseResponse<ColorsModel>> fetchColors({bool forceRefresh = false}) {
    return execute<BaseResponse<ColorsModel>>(
        () => _remote.fetchColors(forceRefresh: forceRefresh));
  }

  @override
  ResultFuture<BaseResponse<bool>> getAppSettings() {
    return execute<BaseResponse<bool>>(
        () => _remote.getAppSettings());
  }

}

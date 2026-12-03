import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';

import '../../data/model/colors_model.dart';

abstract class BaseAuthenticationRepository {
  ResultFuture<ConfigModel> configApp(ConfigModelBody param);
  ResultFuture<BaseResponse<ColorsModel>> fetchColors({bool forceRefresh});
  ResultFuture<BaseResponse<bool>> getAppSettings();


}

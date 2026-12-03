import 'package:general/src/core/base/cache_stamp.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/auth/data/model/colors_model.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';

abstract class BaseAuthenticationRemoteDataSource {

  Future<ConfigModel> getConfigApp(ConfigModelBody configModelBody);

  Future<BaseResponse<bool>> getAppSettings();


  Future<BaseResponse<ColorsModel>> fetchColors({bool forceRefresh});
}

class AuthenticationRemoteDataSourceImp
    extends BaseAuthenticationRemoteDataSource {
  final DioFactory dio;

  AuthenticationRemoteDataSourceImp({required this.dio});

  @override
  Future<ConfigModel> getConfigApp(ConfigModelBody configModelBody) async {
    // Last UTC second the app received/applied colors. Sent so the server
    // compares it and returns colors=changed ONLY when the panel palette is
    // actually newer — turning the per-launch colors fetch into a no-op when
    // nothing changed (save-the-request). null on first launch (no cache yet).
    final colorsUpdatedTime = await BaseStamps.colors.read();
    final body = <String, Object?>{
      'version': configModelBody.appVersion,
      'version_name': ConstantsManager.appVersionName,
      'OS': configModelBody.devicePlatform,
      // Server compares ground_time vs ground_updated_at (background).
      'ground_time': await BaseStamps.ground.read(),
      'color_time': colorsUpdatedTime,
      'colors_updated_time': colorsUpdatedTime,
    };
    for (final param in Places.entries(appCheckParamsPlace)) {
      body[param.id] = await param.get<Future<Object?> Function()>('read')?.call();
    }
    final response = await dio.post(EndPoints.configApp, data: body);

    return ConfigModel.fromJson(response.data);
  }

  @override
  Future<BaseResponse<ColorsModel>> fetchColors({bool forceRefresh = false}) async {
    final response = await dio.get(
      EndPoints.colors,
      cacheDuration: const Duration(hours: 1),
      forceRefresh: forceRefresh,
    );

    return BaseResponse<ColorsModel>.fromJson(
      response.data,
      fromJsonT: (json) => ColorsModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<bool>> getAppSettings() async {
    final response = await dio.get(EndPoints.appSettings);

    return BaseResponse<bool>.fromJson(
      response.data,
      fromJsonT: (json) {
        // Server-driven app settings: title, storage, texts, the realtime
        // connection keys. A change on the panel reaches this client with no rebuild.
        if (json is Map<String, dynamic>) {
          RemoteAppConfig.applyFromSettings(json);
        }
        return true;
      },
    );
  }

}

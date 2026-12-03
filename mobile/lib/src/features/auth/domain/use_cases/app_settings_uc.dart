
import 'package:general/src/core/index.dart';
import '../../auth.dart';

/// Loads `/config/settings` and applies it (title, storage, texts, the
/// realtime connection keys) via `RemoteAppConfig.applyFromSettings` inside the
/// data source. Nothing is parsed or returned.
class AppSettingsUc extends UseCaseWithoutParams<BaseResponse<bool>> {
  final BaseAuthenticationRepository _repo;

  const AppSettingsUc(this._repo);

  @override
  ResultFuture<BaseResponse<bool>> call() async {
    return await _repo.getAppSettings();
  }
}

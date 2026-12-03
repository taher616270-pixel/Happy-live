import 'package:general/src/core/index.dart';
import '../../../domain/use_cases/app_settings_uc.dart';
part 'app_settings_event.dart';
part 'app_settings_state.dart';

/// Loads `/config/settings` so the data source can apply it
/// (`RemoteAppConfig.applyFromSettings`).
class AppSettingsBloc
    extends Bloc<AppSettingsEvent, AppSettingsStates> {
  final AppSettingsUc _appSettingsUc;

  AppSettingsBloc(this._appSettingsUc)
      : super(const AppSettingsStates()) {
    on<FetchAppSettings>(_fetchAppSettings);
  }

  void _fetchAppSettings(
    FetchAppSettings event,
    Emitter<AppSettingsStates> emit,
  ) async {
    emit(state.copyWith(reqState: RequestState.loading));
    final result = await _appSettingsUc();

    result.fold(
      (left) {
        emit(
          state.copyWith(
            reqState: RequestState.error,
            message: NetworkExceptions.getErrorMessage(left),
          ),
        );
      },
      (right) {
        emit(
          state.copyWith(
            reqState: RequestState.loaded,
            message: right.message,
          ),
        );
      },
    );
  }
}

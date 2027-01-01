import 'package:general/src/core/index.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_api.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';

class VipCenterViewState extends Equatable {
  const VipCenterViewState({
    this.settings = const VipSettingsData(),
    this.settingsState = RequestState.idle,
    this.gifts = const [],
    this.giftsState = RequestState.idle,
    this.switching = const {},
    this.message = '',
  });

  final VipSettingsData settings;
  final RequestState settingsState;
  final List<VipGiftEntry> gifts;
  final RequestState giftsState;

  /// The privilege types whose button is waiting for the server.
  final Set<int> switching;

  /// The server's words about the last button that failed; '' when none did.
  final String message;

  VipCenterViewState copyWith({
    VipSettingsData? settings,
    RequestState? settingsState,
    List<VipGiftEntry>? gifts,
    RequestState? giftsState,
    Set<int>? switching,
    String? message,
  }) =>
      VipCenterViewState(
        settings: settings ?? this.settings,
        settingsState: settingsState ?? this.settingsState,
        gifts: gifts ?? this.gifts,
        giftsState: giftsState ?? this.giftsState,
        switching: switching ?? this.switching,
        message: message ?? this.message,
      );

  @override
  List<Object?> get props => [settings, settingsState, gifts, giftsState, switching, message];
}

/// The settings list, the gift history and the privilege buttons of the VIP centre. The levels and the bag stay the VipCenterBloc's.
class VipCenterCubit extends Cubit<VipCenterViewState> {
  VipCenterCubit(this._api) : super(const VipCenterViewState());

  final VipCenterApi _api;

  Future<void> loadSettings() async {
    emit(state.copyWith(settingsState: RequestState.loading));
    final result = await _api.settings();
    if (isClosed) return;
    result.fold(
      (left) => emit(state.copyWith(settingsState: handleErrorResponse(left), message: NetworkExceptions.getErrorMessage(left))),
      (data) => emit(state.copyWith(settings: data, settingsState: RequestState.loaded, message: '')),
    );
  }

  Future<void> loadGifts() async {
    emit(state.copyWith(giftsState: RequestState.loading));
    final result = await _api.gifts();
    if (isClosed) return;
    result.fold(
      (left) => emit(state.copyWith(giftsState: handleErrorResponse(left))),
      (data) => emit(state.copyWith(gifts: data, giftsState: RequestState.loaded)),
    );
  }

  /// Flips the button at once and tells the server; a refusal puts the button back and keeps the server's words in [VipCenterViewState.message].
  Future<void> switchPrivilege(VipSettingRow row, bool on) async {
    if (state.switching.contains(row.type) || !row.unlocked || !row.switchable) return;
    emit(state.copyWith(settings: state.settings.withRow(row.withOn(on)), switching: {...state.switching, row.type}, message: ''));
    final result = await _api.switchPrivilege(row.type, on);
    if (isClosed) return;
    final still = {...state.switching}..remove(row.type);
    result.fold(
      (left) => emit(state.copyWith(settings: state.settings.withRow(row), switching: still, message: NetworkExceptions.getErrorMessage(left))),
      (server) => emit(state.copyWith(settings: state.settings.withRow(server), switching: still)),
    );
  }
}

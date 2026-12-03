import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:general/src/core/constants/enums.dart';
import 'package:general/src/core/notification_settings/notification_settings_repository.dart';

class NotificationSettingsState extends Equatable {
  const NotificationSettingsState({
    this.status = RequestState.idle,
    this.settings,
    this.pending = const {},
    this.failedKey,
  });

  final RequestState status;
  final NotificationSettings? settings;

  /// `type|channel` of the switches with a change on its way to the server;
  /// each is locked so a second tap can never race the first answer.
  final Set<String> pending;

  /// The `type|channel` whose last change the server did not take (the switch
  /// went back); the screen tells the user once.
  final String? failedKey;

  NotificationSettingsState copyWith({
    RequestState? status,
    NotificationSettings? settings,
    Set<String>? pending,
    String? failedKey,
  }) =>
      NotificationSettingsState(
        status: status ?? this.status,
        settings: settings ?? this.settings,
        pending: pending ?? this.pending,
        failedKey: failedKey,
      );

  @override
  List<Object?> get props => [status, settings, pending, failedKey];
}

String notificationSwitchKey(String type, NotificationChannel channel) =>
    '$type|${channel.wire}';

/// The state lives on the server (nothing is stored on the device): a switch
/// moves at once, and goes back when the server refuses or cannot be reached.
class NotificationSettingsCubit extends Cubit<NotificationSettingsState> {
  NotificationSettingsCubit(this._repository)
      : super(const NotificationSettingsState());

  final NotificationSettingsRepository _repository;

  Future<void> load() async {
    emit(state.copyWith(status: RequestState.loading));
    try {
      final settings = await _repository.fetch();
      emit(state.copyWith(
        status:
            settings.groups.isEmpty ? RequestState.empty : RequestState.loaded,
        settings: settings,
      ));
    } catch (_) {
      emit(state.copyWith(status: RequestState.error));
    }
  }

  Future<void> toggle(
      String type, NotificationChannel channel, bool enabled) async {
    final key = notificationSwitchKey(type, channel);
    final current = state.settings;
    final item = current?.type(type);
    if (current == null || item == null) return;
    if (state.pending.contains(key)) return;
    if (item.mandatory && channel == NotificationChannel.inApp) return;
    final before = item.valueOf(channel);
    if (before == enabled) return;

    emit(state.copyWith(
      settings: current.withChannel(type, channel, enabled),
      pending: {...state.pending, key},
    ));
    var stored = true;
    try {
      await _repository.setChannel(type, channel, enabled);
    } catch (_) {
      stored = false;
    }
    if (isClosed) return;
    final pending = {...state.pending}..remove(key);
    emit(stored
        ? state.copyWith(pending: pending)
        : state.copyWith(
            settings: state.settings!.withChannel(type, channel, before),
            pending: pending,
            failedKey: key,
          ));
  }
}

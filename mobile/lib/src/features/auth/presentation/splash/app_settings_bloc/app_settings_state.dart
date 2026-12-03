part of 'app_settings_bloc.dart';


class AppSettingsStates extends Equatable {
  final RequestState reqState;
  final String message;

  const AppSettingsStates(
      {this.reqState = RequestState.idle, this.message = ''});



  AppSettingsStates copyWith({
    RequestState? reqState,
    String? message,
  }) {
    return AppSettingsStates(
      reqState: reqState ?? this.reqState,
      message: message ?? this.message,
    );
  }

  @override
  List<Object?> get props => [
    message,
    reqState,
  ];
}

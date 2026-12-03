part of 'app_settings_bloc.dart';

sealed class AppSettingsEvent extends Equatable {
  const AppSettingsEvent();

  @override
  List<Object?> get props => [];
}

final class FetchAppSettings extends AppSettingsEvent {
  const FetchAppSettings();

  @override
  List<Object?> get props => [];
}

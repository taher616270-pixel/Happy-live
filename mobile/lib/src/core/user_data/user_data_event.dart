part of 'package:general/src/core/user_data/user_data_bloc.dart';

abstract class BaseGetMyDataEvent extends Equatable {
  const BaseGetMyDataEvent();

  @override
  List<Object?> get props => [];
}

class FetchMyDataEvent extends BaseGetMyDataEvent {
  final bool isLoading;
  /// Also load the app settings (`/config/settings`) once the data is in.
  final bool loadSettings;
  /// Set by the bloc itself when it asks again after waiting for a saved token.
  final bool retried;

  /// Completed when this fetch is over (answered, failed, or handed on to its own retry), so a pull-to-refresh can wait for it.
  final Completer<void>? done;
  const FetchMyDataEvent({
    this.isLoading = true,
    this.loadSettings = false,
    this.retried = false,
    this.done,
  });

  @override
  List<Object?> get props => [isLoading, loadSettings, retried];
}

class FetchUserEvent extends BaseGetMyDataEvent {
  final String userId;
  final Map<String, String>? query;
  final bool isLoading;

  /// Completed when this fetch is over, so a pull-to-refresh can wait for it.
  final Completer<void>? done;

  const FetchUserEvent(
      {required this.userId, this.query, this.isLoading = true, this.done});

  @override
  List<Object?> get props => [userId, query, isLoading];
}

/// Publishes the held user ([MyDataModel.getInstance]) after a feature changed
/// part of it, so the screens listening to this bloc redraw.
class UpdateLocalDataEvent extends BaseGetMyDataEvent {
  final MyDataModel userEntity;

  const UpdateLocalDataEvent({required this.userEntity});

  @override
  List<Object?> get props => [userEntity];
}

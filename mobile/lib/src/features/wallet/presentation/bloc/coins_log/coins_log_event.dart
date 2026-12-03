part of 'coins_log_bloc.dart';

abstract class CoinsLogEvent extends Equatable {
  const CoinsLogEvent();

  @override
  List<Object?> get props => [];
}

class GetCoinsLogEvent extends CoinsLogEvent {
  final bool isFirstLoading;
  final bool isRefresh;

  const GetCoinsLogEvent({this.isFirstLoading = true, this.isRefresh = false});

  @override
  List<Object?> get props => [isFirstLoading, isRefresh];
}

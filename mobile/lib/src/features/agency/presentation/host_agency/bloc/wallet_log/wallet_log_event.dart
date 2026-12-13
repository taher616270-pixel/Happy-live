part of 'wallet_log_bloc.dart';

abstract class WalletLogEvent extends Equatable {
  const WalletLogEvent();

  @override
  List<Object?> get props => [];
}

class GetWalletLogEvent extends WalletLogEvent {
  final bool isFirstLoading;
  final bool isRefresh;

  const GetWalletLogEvent({this.isFirstLoading = true, this.isRefresh = false});

  @override
  List<Object?> get props => [isFirstLoading, isRefresh];
}

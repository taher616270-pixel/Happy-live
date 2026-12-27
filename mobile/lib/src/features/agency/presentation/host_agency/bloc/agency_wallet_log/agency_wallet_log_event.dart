part of 'agency_wallet_log_bloc.dart';

abstract class AgencyWalletLogEvent extends Equatable {
  const AgencyWalletLogEvent();

  @override
  List<Object?> get props => [];
}

class GetAgencyWalletLogEvent extends AgencyWalletLogEvent {
  final bool isFirstLoading;
  final bool isRefresh;

  const GetAgencyWalletLogEvent(
      {this.isFirstLoading = true, this.isRefresh = false});

  @override
  List<Object?> get props => [isFirstLoading, isRefresh];
}

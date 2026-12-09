part of 'wallet_log_bloc.dart';

class WalletLogState extends Equatable {
  final List<WalletLogEntity>? data;
  final RequestState requestState;
  final String error;
  final int currentPage;
  final int lastPage;
  final bool isPaginating;

  const WalletLogState({
    this.data,
    this.requestState = RequestState.loading,
    this.error = "",
    this.currentPage = 1,
    this.lastPage = -1,
    this.isPaginating = false,
  });

  bool get canLoadMore => lastPage > currentPage && !isPaginating;

  WalletLogState copyWith({
    List<WalletLogEntity>? data,
    RequestState? requestState,
    String? error,
    int? currentPage,
    int? lastPage,
    bool? isPaginating,
  }) {
    return WalletLogState(
      data: data ?? this.data,
      requestState: requestState ?? this.requestState,
      error: error ?? this.error,
      currentPage: currentPage ?? this.currentPage,
      lastPage: lastPage ?? this.lastPage,
      isPaginating: isPaginating ?? this.isPaginating,
    );
  }

  @override
  List<Object?> get props =>
      [data, requestState, error, currentPage, lastPage, isPaginating];
}

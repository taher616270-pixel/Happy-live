part of 'coins_log_bloc.dart';

class CoinsLogState extends Equatable {
  final List<CoinsLogEntity>? data;
  final RequestState requestState;
  final String error;
  final int currentPage;
  final int lastPage;
  final bool isPaginating;

  const CoinsLogState({
    this.data,
    this.requestState = RequestState.loading,
    this.error = "",
    this.currentPage = 1,
    this.lastPage = -1,
    this.isPaginating = false,
  });

  bool get canLoadMore => lastPage > currentPage && !isPaginating;

  CoinsLogState copyWith({
    List<CoinsLogEntity>? data,
    RequestState? requestState,
    String? error,
    int? currentPage,
    int? lastPage,
    bool? isPaginating,
  }) {
    return CoinsLogState(
      data: data ?? this.data,
      requestState: requestState ?? this.requestState,
      error: error ?? this.error,
      currentPage: currentPage ?? this.currentPage,
      lastPage: lastPage ?? this.lastPage,
      isPaginating: isPaginating ?? this.isPaginating,
    );
  }

  @override
  List<Object?> get props => [
    data,
    requestState,
    error,
    currentPage,
    lastPage,
    isPaginating,
  ];
}

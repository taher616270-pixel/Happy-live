part of 'all_targets_bloc.dart';

class AllTargetsState extends Equatable {
  final List<AgencyTargetEntity>? data;
  final RequestState requestState;
  final String error;

  const AllTargetsState({
    this.data,
    this.requestState = RequestState.loading,
    this.error = "",
  });

  AllTargetsState copyWith({
    List<AgencyTargetEntity>? data,
    RequestState? requestState,
    String? error,
  }) {
    return AllTargetsState(
      data: data ?? this.data,
      requestState: requestState ?? this.requestState,
      error: error ?? this.error,
    );
  }

  @override
  List<Object?> get props => [data, requestState, error];
}

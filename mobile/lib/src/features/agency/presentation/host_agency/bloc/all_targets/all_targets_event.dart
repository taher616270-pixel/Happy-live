part of 'all_targets_bloc.dart';

abstract class AllTargetsEvent extends Equatable {
  const AllTargetsEvent();

  @override
  List<Object?> get props => [];
}

class GetAllTargetsEvent extends AllTargetsEvent {
  final bool isFirstLoading;

  const GetAllTargetsEvent({this.isFirstLoading = true});

  @override
  List<Object?> get props => [isFirstLoading];
}

import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/social/follow_outcome.dart';
import 'package:general/src/features/profile/social/domain/use_case/follow_unfollow_use_case.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_bloc.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_event.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_make_follow_unfollow/follow_event.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_make_follow_unfollow/follow_state.dart';

class FollowBloc extends Bloc<BaseFollowEvent, FollowState> {
  final MakeUnFollowUseCase makeUnFollowUseCase;
  final MakeFollowUseCase makeFollowUseCase;

  FollowBloc({
    required this.makeUnFollowUseCase,
    required this.makeFollowUseCase,
  }) : super(FollowInitial()) {
    on<FollowEvent>(_makeFollowEvent);
    on<UnFollowEvent>(_makeUnFollowEvent);
  }

  /// The follow call. The lists and my counts change at once, before the server answers; when it refuses, they go back to what they were and the
  /// outcome carries its words. The screens outside this feature ask for it through the base's SocialPort and read the outcome.
  Future<FollowOutcome> performFollow(String userId) =>
      _ahead(makeFollowUseCase.call(userId), MakeFollowLocallyEvent(userId: userId));

  Future<FollowOutcome> performUnfollow(String userId) =>
      _ahead(makeUnFollowUseCase.call(userId), MakeUnfollowLocallyEvent(userId: userId));

  Future<FollowOutcome> _ahead(ResultFuture<BaseResponse<String>> call, BaseGetFollowerOrFollowingEvent local) async {
    final lists = di<GetFollowerOrFollowingBloc>();
    final before = GetFollowerOrFollowingBloc.snapshotOf(lists.state);
    lists.add(local);
    final result = await call;
    return result.fold(
      (left) {
        lists.add(RestoreSocialEvent(before));
        return FollowOutcome.failed(NetworkExceptions.getErrorMessage(left));
      },
      (right) => const FollowOutcome.done(),
    );
  }

  Future<void> _makeFollowEvent(
      FollowEvent event, Emitter<FollowState> emit) async {
    emit(const FollowSuccessState(
      massage: BaseResponse<String>(
        success: true,
        message: '',
        data: null,
      ),
    ));

    final outcome = await performFollow(event.userEntity.id.toString());
    if (!outcome.ok) {
      emit(FollowErrorState(error: outcome.error ?? ''));
    }
  }

  Future<void> _makeUnFollowEvent(
    UnFollowEvent event,
    Emitter<FollowState> emit,
  ) async {
    emit(const UnFollowSuccessState(
      massage: BaseResponse<String>(
        success: true,
        message: '',
        data: null,
      ),
    ));

    final outcome = await performUnfollow(event.userId);
    if (!outcome.ok) {
      emit(UnFollowErrorState(error: outcome.error ?? ''));
    }
  }
}

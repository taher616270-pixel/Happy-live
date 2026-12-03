import 'package:general/src/features/mall/bag_types.dart';
import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/core/base/user_cache_invalidation.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/mall/bag_item_parameters.dart';

part 'use_un_use_event.dart';

part 'use_un_use_state.dart';

class UseUnUseBloc extends Bloc<BaseUseUnUseEvent, UseUnUseState> {
  final UnUseBagItemUseCase unUseBagItemUseCase;
  final UseBagItemUseCase useBagItemUseCase;

  UseUnUseBloc(
      {required this.unUseBagItemUseCase,
      required this.useBagItemUseCase})
      : super(const UseUnUseState()) {
    on<UnUseEvent>(_unUseEvent);
    on<UseEvent>(_useEvent);
  }

  FutureOr<void> _useEvent(UseEvent event, Emitter<UseUnUseState> emit) async {
    final result = await useBagItemUseCase(event.param);
    result.fold((failure) {
      emit(state.copyWith(
          useState: RequestState.error,
          useError: NetworkExceptions.getErrorMessage(failure)));
      AppToast.error(navKey.currentContext, state.useError ?? "");
    }, (success) {
      emit(
        state.copyWith(
          useSuccess: success.message,
          useState: RequestState.loaded,
        ),
      );
      di<FetchUserDataBloc>().add(const FetchMyDataEvent());
      di<MyBagBloc>().add(
        LocalChangeDataEvent(
          itemId: event.param.itemId!,
          tabType: event.tabType,
          useType: true,
        ),
      );
      UserCacheInvalidation.invalidate(MyDataModel.getInstance().id ?? -1);
      AppToast.success(navKey.currentContext, state.useSuccess ?? "");
    });
  }

  FutureOr<void> _unUseEvent(
      UnUseEvent event, Emitter<UseUnUseState> emit) async {
    final result = await unUseBagItemUseCase(event.param);
    result.fold((failure) {
      emit(state.copyWith(
          unUseState: RequestState.error,
          unUseError: NetworkExceptions.getErrorMessage(failure)));
      AppToast.error(navKey.currentContext, state.unUseError ?? "");
    }, (success) {
      di<FetchUserDataBloc>().add(const FetchMyDataEvent());
      di<MyBagBloc>().add(
        LocalChangeDataEvent(
          itemId: event.param.itemId!,
          tabType: event.tabType,
          useType: false,
        ),
      );
      UserCacheInvalidation.invalidate(MyDataModel.getInstance().id ?? -1);
      AppToast.success(navKey.currentContext, state.unUseSuccess ?? "");
      emit(
        state.copyWith(
          unUseSuccess: success.message,
          unUseState: RequestState.loaded,
        ),
      );
    });
  }
}

import 'dart:async';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/app_messages_entity.dart';
import 'package:general/src/features/layout/notifications/get_system_chat_uc.dart';
import 'package:general/src/features/layout/notifications/system_official_param.dart';

part 'system_chat_events.dart';

part 'system_chat_states.dart';

class GetSystemChatBloc extends Bloc<SystemChatEvents, GetSystemChatsStates> {
  final GetSystemChatUC _getSystemChatUC;

  GetSystemChatBloc({required GetSystemChatUC getSystemChatUC})
      : _getSystemChatUC = getSystemChatUC,
        super(const GetSystemChatsStates()) {
    on<GetSystemChatEvent>(_fetchSystemMessageEvent);
    on<LoadMoreSystemChatEvent>(_loadMoreSystemMessages);
  }

  FutureOr<void> _fetchSystemMessageEvent(
    GetSystemChatEvent event,
    Emitter<GetSystemChatsStates> emit,
  ) async {
    try {
      emit(state.copyWith(systemReqState: RequestState.loading, systemPage: 1));

      final result =
          await _getSystemChatUC(const SystemOfficialParam(type: 1, page: 1));
      result.fold(
        (left) => emit(state.copyWith(systemReqState: handleErrorResponse(left))),
        (right) {
          emit(state.copyWith(
            systemEntity: right.data ?? [],
            systemReqState: handleLoadedResponse(right.data),
            hasReachedMaxSystem: (right.data?.isEmpty ?? true),
            loadMoreFailed: false,
          ));
        },
      );
    } finally {
      event.done?.complete();
    }
  }

  FutureOr<void> _loadMoreSystemMessages(
    LoadMoreSystemChatEvent event,
    Emitter<GetSystemChatsStates> emit,
  ) async {
    if (state.hasReachedMaxSystem) return;

    final nextPage = state.systemPage + 1;
    final result =
        await _getSystemChatUC(SystemOfficialParam(type: 1, page: nextPage));

    result.fold(
      (left) => emit(state.copyWith(loadMoreFailed: true)),
      (right) {
        final newData = right.data ?? [];
        emit(state.copyWith(
          systemEntity: [...state.systemEntity, ...newData],
          systemPage: nextPage,
          hasReachedMaxSystem: newData.isEmpty,
          loadMoreFailed: false,
        ));
      },
    );
  }
}

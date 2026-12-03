part of 'system_chat_bloc.dart';
class GetSystemChatsStates extends Equatable {
  final RequestState systemReqState;
  final List<SystemAndOfficialMessagesEntity> systemEntity;
  final bool hasReachedMaxSystem;
  final int systemPage;

  /// The next page was asked for and the answer was a failure: the list says so and offers a retry. Cleared by the next answer that brings a page.
  final bool loadMoreFailed;

  const GetSystemChatsStates({
    this.systemReqState = RequestState.idle,
    this.systemEntity = const [],
    this.hasReachedMaxSystem = false,
    this.systemPage = 1,
    this.loadMoreFailed = false,
  });

  GetSystemChatsStates copyWith({
    RequestState? systemReqState,
    List<SystemAndOfficialMessagesEntity>? systemEntity,
    bool? hasReachedMaxSystem,
    int? systemPage,
    bool? loadMoreFailed,
  }) {
    return GetSystemChatsStates(
      systemReqState: systemReqState ?? this.systemReqState,
      systemEntity: systemEntity ?? this.systemEntity,
      hasReachedMaxSystem: hasReachedMaxSystem ?? this.hasReachedMaxSystem,
      systemPage: systemPage ?? this.systemPage,
      loadMoreFailed: loadMoreFailed ?? this.loadMoreFailed,
    );
  }

  @override
  List<Object?> get props => [
    systemReqState,
    systemEntity,
    hasReachedMaxSystem,
    systemPage,
    loadMoreFailed,
  ];
}

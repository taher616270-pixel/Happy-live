import 'dart:async';

import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/auth_service.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';

import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/app_settings/settings_fetcher.dart';

part 'user_data_event.dart';

part 'user_data_state.dart';

class FetchUserDataBloc extends Bloc<BaseGetMyDataEvent, FetchUserDataState> {
  final FetchMyDataUseCase _fetchMyDataUC;
  final FetchUserDataUseCase _fetchUserDataUC;

  /// Subscription to the events the realtime connection delivers; each goes to
  /// the handler registered under its name.
  StreamSubscription<RealtimeEvent>? _eventsSub;

  /// Account id the Firebase custom token was last requested for.

  FetchUserDataBloc(
    this._fetchMyDataUC,
    this._fetchUserDataUC,
  ) : super(const FetchUserDataState()) {
    on<FetchMyDataEvent>(_fetchMyDataEvent);
    on<FetchUserEvent>(_fetchUserDataEvent);
    on<UpdateLocalDataEvent>(_updateLocalData);
  }

  Future<void> _updateLocalData(
    UpdateLocalDataEvent event,
    Emitter<FetchUserDataState> emit,
  ) async {
    emit(state.copyWith(
      userEntity: event.userEntity,
    ));
  }

  Future<void> _fetchMyDataEvent(
    FetchMyDataEvent event,
    Emitter<FetchUserDataState> emit,
  ) async {
    var handedOn = false;
    try {
      handedOn = await _fetchMyData(event, emit);
    } finally {
      if (!handedOn && !(event.done?.isCompleted ?? true)) event.done!.complete();
    }
  }

  /// True when the fetch was handed to a retry event that carries [FetchMyDataEvent.done] on.
  Future<bool> _fetchMyData(
    FetchMyDataEvent event,
    Emitter<FetchUserDataState> emit,
  ) async {
    if (event.isLoading == true) {
      emit(state.copyWith(reqState: RequestState.loading));
    }
    final result = await _fetchMyDataUC();

    switch (result) {
      case Left(value: final left):
        // Asked before the session's token was saved (the layout opens while a sign-in is still writing
        // it): the request was answered locally as unauthorised, the server never saw it. Wait for the
        // token and ask once more instead of leaving the screen on an error nobody retries.
        if (!event.retried && !AuthService().isAuthenticated) {
          if (await _tokenSaved()) {
            add(FetchMyDataEvent(
              isLoading: false,
              loadSettings: event.loadSettings,
              retried: true,
              done: event.done,
            ));
            return true;
          }
        }
        if (event.loadSettings && AuthService().isAuthenticated) {
          SettingsFetcher.request();
        }
        FirstInfoGate.failed();
        Methods.recordNonFatal(
          StateError('my-data failed: $left (authenticated: ${AuthService().isAuthenticated})'),
          StackTrace.current,
          reason: 'FetchMyDataEvent',
        );
        // A pull or a background refresh that fails while the page already has the user's data keeps the page: one
        // dropped request must not turn a drawn page into an error. The error view is for a page with nothing to draw,
        // for the retry button (isLoading true) and for a ban.
        final keepsPage = event.isLoading != true && state.userEntity != null && left is! UserBanned;
        if (keepsPage) return false;
        emit(
          state.copyWith(
            reqState: handleErrorResponse(left),
            message: NetworkExceptions.getErrorMessage(left),
          ),
        );
      case Right(value: final right):
        Methods.identifyUserForCrashlytics();

        // (User data comes from the backend /users/details + Hive cache.)

        emit(
          state.copyWith(
            userEntity: right.data ?? const MyDataEntity(),
            reqState: handleLoadedResponse<MyDataEntity>(right.data),
          ),
        );

        FirstInfoGate.apply(right.data);

        // The events of the realtime connection reach their handlers through
        // one stream, wired once: repeated my-data fetches must not attach
        // duplicate listeners.
        if (_eventsSub == null) {
          _listenToRealtimeEvents();
        }

        // Pull the server-driven app settings (/config/settings ->
        // applyFromSettings), the realtime connection keys among them, so the
        // admin panel actually controls the client.
        if (event.loadSettings) {
          SettingsFetcher.request();
        }
    }
    return false;
  }

  /// Whether a session token shows up within a few seconds.
  @visibleForTesting
  static Duration tokenWait = const Duration(seconds: 5);

  Future<bool> _tokenSaved() async {
    final deadline = DateTime.now().add(tokenWait);
    while (DateTime.now().isBefore(deadline)) {
      if (AuthService().isAuthenticated) return true;
      await Future<void>.delayed(const Duration(milliseconds: 200));
    }
    return AuthService().isAuthenticated;
  }

  Future<void> _fetchUserDataEvent(
    FetchUserEvent event,
    Emitter<FetchUserDataState> emit,
  ) async {
    if (event.isLoading == true) {
      emit(state.copyWith(reqStateUser: RequestState.loading));
    }
    try {
      await _fetchUser(event, emit);
    } finally {
      if (!(event.done?.isCompleted ?? true)) event.done!.complete();
    }
  }

  Future<void> _fetchUser(
    FetchUserEvent event,
    Emitter<FetchUserDataState> emit,
  ) async {
    final result = await _fetchUserDataUC(
      GetUserDataParameter(
        userId: event.userId,
        query: event.query,
      ),
    );

    result.fold(
      (left) {
        emit(
          state.copyWith(
            reqStateUser: handleErrorResponse(left),
            message: NetworkExceptions.getErrorMessage(left),
          ),
        );
      },
      (right) {
        emit(
          state.copyWith(
            otherUserEntity: right.data ?? const UserEntity(),
            reqStateUser: handleLoadedResponse<UserEntity>(right.data),
          ),
        );
      },
    );
  }

  /// Subscribes once to the shared [RealtimeLinks.events] stream and hands each
  /// event to the handler registered under its name. Wired on my-data load
  /// (guarded by [_eventsSub] against duplicate listeners).
  void _listenToRealtimeEvents() {
    final stream = RealtimeLinks.events;
    _eventsSub = stream.listen((RealtimeEvent event) {
      // An event its owner registered goes to that owner's handler; the
      // registry also drops the copy when the viewer is inside the session it
      // is about (the in-session copy shows it).
      if (realtimeEventHandlers.all.any((h) => h.id == event.event)) {
        dispatchRealtimeEvent(
          event.event,
          event.payload,
          inSession: ActiveSessions.any,
          currentSessionId: ActiveSessions.currentId,
        );
        return;
      }
    });
  }

  @override
  Future<void> close() {
    _eventsSub?.cancel();
    _eventsSub = null;
    return super.close();
  }
}

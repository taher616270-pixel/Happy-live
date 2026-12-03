import 'dart:async';

import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/features/chats/data/engine/realtime_client.dart';
import 'package:general/src/features/messages/messages.dart';

part 'user_online_event.dart';
part 'user_online_state.dart';

/// "Online" and "last seen" of the peer of the open conversation. With Pusher on, Pusher says it: the peer is a member of the
/// pair's presence channel while he has the conversation open ([RealtimeClient.presenceOf]) and the watchlist tells when he comes
/// online or goes offline; no timer asks the server. One fetch gives the last-seen time, which neither carries. With Pusher off the
/// status is asked every [pollEvery] while the conversation is open.
class UserOnlineBloc extends Bloc<BaseUserOnlineEvent, UserOnlineState> {
  final OnlineUserUC _onlineUserUC;
  final bool Function() _pusherOn;
  final Stream<WatchlistChange> Function() _watchlist;
  final Duration pollEvery;

  String? _watchedUserId;
  StreamSubscription<PeerPresence>? _presenceSub;
  StreamSubscription<WatchlistChange>? _watchlistSub;
  Timer? _poll;

  UserOnlineBloc(
    this._onlineUserUC, {
    bool Function()? pusherOn,
    Stream<WatchlistChange> Function()? watchlist,
    this.pollEvery = const Duration(seconds: 10),
  })  : _pusherOn = pusherOn ?? (() => RemoteAppConfig.realtimeListenable.value == true),
        _watchlist = watchlist ?? (() => RealtimeLinks.current.watchlist),
        super(const UserOnlineState()) {
    on<UserOnlineEvent>(_userOnlineEvent);
    on<UserPresenceChangedEvent>(_userPresenceChangedEvent);
    on<_PeerLeftEvent>(_peerLeftEvent);
    on<_PollEvent>(_pollEvent);
    on<StopUserPresenceEvent>(_stopUserPresenceEvent);
  }

  Future<void> _userOnlineEvent(
    UserOnlineEvent event,
    Emitter<UserOnlineState> emit,
  ) async {
    _watchedUserId = event.userId;
    emit(state.copyWith(reqState: RequestState.loading, online: 0));
    _stopWatching();
    if (_pusherOn()) {
      _watchPresence(event.userId);
    } else {
      _poll = Timer.periodic(pollEvery, (_) {
        if (!isClosed) add(const _PollEvent());
      });
    }
    await _fetch(emit);
  }

  void _watchPresence(String? userId) {
    final peer = int.tryParse(userId ?? '');
    if (peer == null) return;
    _watchlistSub = _watchlist().where((c) => c.userId == '$peer').listen((c) {
      if (isClosed) return;
      if (c.online) {
        add(UserPresenceChangedEvent(userId: userId, online: 1));
      } else {
        add(_PeerLeftEvent(userId: userId));
      }
    });
    if (!di.isRegistered<RealtimeClient>()) return;
    _presenceSub = di<RealtimeClient>().presenceOf(peer).listen((p) {
      if (isClosed) return;
      if (p.online) {
        add(UserPresenceChangedEvent(userId: userId, online: 1));
      } else {
        add(_PeerLeftEvent(userId: userId));
      }
    });
  }

  /// Pusher says the peer is in the conversation: online, applied directly.
  void _userPresenceChangedEvent(
    UserPresenceChangedEvent event,
    Emitter<UserOnlineState> emit,
  ) {
    emit(
      state.copyWith(
        online: event.online,
        lastSeen: event.lastSeen,
        reqState: RequestState.loaded,
      ),
    );
  }

  /// The peer left the conversation or went offline: ask once when he was last seen (he may still be in the app).
  Future<void> _peerLeftEvent(
    _PeerLeftEvent event,
    Emitter<UserOnlineState> emit,
  ) async {
    await _fetch(emit);
  }

  Future<void> _pollEvent(_PollEvent event, Emitter<UserOnlineState> emit) async {
    await _fetch(emit);
  }

  void _stopWatching() {
    _presenceSub?.cancel();
    _presenceSub = null;
    _watchlistSub?.cancel();
    _watchlistSub = null;
    _poll?.cancel();
    _poll = null;
  }

  void _stopUserPresenceEvent(
    StopUserPresenceEvent event,
    Emitter<UserOnlineState> emit,
  ) {
    _stopWatching();
    _watchedUserId = null;
  }

  Future<void> _fetch(Emitter<UserOnlineState> emit) async {
    final userId = _watchedUserId;
    if (userId == null) return;
    final result = await _onlineUserUC.call(userId);
    if (emit.isDone) return;
    result.fold(
      (left) {
        if (state.reqState == RequestState.loading) {
          emit(state.copyWith(reqState: RequestState.error));
        }
      },
      (right) => emit(
        state.copyWith(
          online: right.online,
          lastSeen: right.lastSeen,
          reqState: RequestState.loaded,
        ),
      ),
    );
  }

  @override
  Future<void> close() {
    _stopWatching();
    return super.close();
  }
}

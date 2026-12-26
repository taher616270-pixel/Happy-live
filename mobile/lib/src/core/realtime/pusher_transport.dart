import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:dio/dio.dart';
import 'package:firebase_crashlytics/firebase_crashlytics.dart';
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/widgets.dart';
import 'package:general/src/core/network/crash_report_rule.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/network/network_exceptions.dart';
import 'package:general/src/core/realtime/pusher_web_port.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/core/services/ban_service.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:pusher_channels_flutter/pusher_channels_flutter.dart';
import 'package:general/src/core/network/swallowed.dart';

/// What the server answers for a private channel: `{"auth": "<key>:<signature>"}`.
typedef RealtimeAuthorizer = Future<Map<String, dynamic>> Function(
  String channel,
  String socketId,
);

/// What the server answers for the user authentication: `{"auth": "<key>:<signature>", "user_data": "<json>"}`.
typedef RealtimeUserAuthorizer = Future<Map<String, dynamic>> Function(String socketId);

/// The thin seam over the Pusher plugin, so the transport can be driven
/// without a platform channel.
abstract interface class PusherPort {
  Future<void> init({
    required String apiKey,
    required String cluster,
    required void Function(String current, String previous) onConnectionState,
    required void Function(String message, int? code, dynamic error) onError,
    required void Function(PusherEvent event) onEvent,
    required void Function(String message, dynamic error) onSubscriptionError,
    required Future<dynamic> Function(String channel, String socketId)
        onAuthorizer,
    required Future<dynamic> Function(String socketId) onUserAuthentication,
    required void Function(String event, dynamic data) onUserEvent,
    required void Function(String channel, String id, dynamic info) onMemberAdded,
    required void Function(String channel, String id, dynamic info) onMemberRemoved,
  });

  Future<void> connect();

  Future<void> disconnect();

  /// Joins [channel]. The name decides the kind: `private-` is authorized, `private-encrypted-` is authorized and its
  /// events come decrypted, `presence-` is authorized and reports its members.
  Future<void> subscribe(String channel);

  Future<void> unsubscribe(String channel);

  /// Signs the user in on the connection (user authentication; the server then pushes the user's watchlist events).
  Future<void> signIn();

  /// A client event on a private or presence channel; [data] is the JSON text.
  Future<void> trigger(String channel, String event, String data);

  Future<String?> socketId();
}

class _PluginPort implements PusherPort {
  PusherChannelsFlutter get _pusher => PusherChannelsFlutter.getInstance();

  @override
  Future<void> init({
    required String apiKey,
    required String cluster,
    required void Function(String current, String previous) onConnectionState,
    required void Function(String message, int? code, dynamic error) onError,
    required void Function(PusherEvent event) onEvent,
    required void Function(String message, dynamic error) onSubscriptionError,
    required Future<dynamic> Function(String channel, String socketId)
        onAuthorizer,
    required Future<dynamic> Function(String socketId) onUserAuthentication,
    required void Function(String event, dynamic data) onUserEvent,
    required void Function(String channel, String id, dynamic info) onMemberAdded,
    required void Function(String channel, String id, dynamic info) onMemberRemoved,
  }) =>
      _pusher.init(
        apiKey: apiKey,
        cluster: cluster,
        useTLS: true,
        onConnectionStateChange: onConnectionState,
        onError: onError,
        onEvent: onEvent,
        onSubscriptionError: onSubscriptionError,
        onAuthorizer: (channel, socketId, _) => onAuthorizer(channel, socketId),
        onUserAuthentication: onUserAuthentication,
        onUserEvent: onUserEvent,
        onMemberAdded: (channel, member) => onMemberAdded(channel, member.userId, member.userInfo),
        onMemberRemoved: (channel, member) => onMemberRemoved(channel, member.userId, member.userInfo),
      );

  @override
  Future<void> connect() => _pusher.connect();

  @override
  Future<void> disconnect() => _pusher.disconnect();

  @override
  Future<void> subscribe(String channel) =>
      _pusher.subscribe(channelName: channel);

  @override
  Future<void> unsubscribe(String channel) =>
      _pusher.unsubscribe(channelName: channel);

  @override
  Future<void> signIn() => _pusher.signin();

  @override
  Future<void> trigger(String channel, String event, String data) =>
      _pusher.trigger(PusherEvent(channelName: channel, eventName: event, data: data));

  @override
  Future<String?> socketId() async {
    final id = await _pusher.getSocketId();
    return id.isEmpty || id == 'null' ? null : id;
  }
}

/// The one realtime connection, on Pusher: connect with the key and cluster
/// from `/config/settings`, subscribe to channels by name, hand out their
/// events by name. A private channel is authorized by the server with the
/// signed-in user's token. It knows no feature.
///
/// The app lifecycle is followed here: a sustained background releases the
/// connection (the OS kills a backgrounded socket silently) and the return to
/// the foreground opens it again; the channels stay subscribed throughout.
class PusherTransport with WidgetsBindingObserver implements RealtimeLink {
  PusherTransport({
    PusherPort? port,
    RealtimeAuthorizer? authorizer,
    RealtimeUserAuthorizer? userAuthorizer,
  })  : _port = port ?? (kIsWeb ? WebPusherPort() : _PluginPort()),
        _authorizer = authorizer ?? _authorizeOverHttp,
        _userAuthorizer = userAuthorizer ?? _authenticateOverHttp;

  final PusherPort _port;
  final RealtimeAuthorizer _authorizer;
  final RealtimeUserAuthorizer _userAuthorizer;

  final Map<String, StreamController<RealtimeEvent>> _channels = {};
  final StreamController<RealtimeEvent> _all =
      StreamController<RealtimeEvent>.broadcast();
  final StreamController<bool> _connection = StreamController<bool>.broadcast();
  final StreamController<void> _established = StreamController<void>.broadcast();
  final StreamController<WatchlistChange> _watchlist = StreamController<WatchlistChange>.broadcast();

  /// Channels the server refused for this user: asking again can never succeed.
  final Set<String> _refused = {};

  /// Channels whose authorization failed (consecutive failures each) and are waiting to be subscribed again. Cleared by the
  /// channel's join, its removal, or the end of the session.
  final Map<String, int> _authFailures = {};
  /// When each failed channel is due for another try (in the order they failed); one timer wakes them as the budget allows.
  final Map<String, DateTime> _authDue = {};

  /// Channels woken by the retry with a request slot already taken for them.
  final Set<String> _tickets = {};
  final Set<String> _authInFlight = {};
  final Set<String> _joined = {};
  final Map<String, Timer> _joinWatch = {};
  Timer? _authPump;
  Timer? _catchUp;
  DateTime? _catchUpFirst;
  final List<DateTime> _authStamps = [];
  DateTime? _authPausedUntil;

  bool _started = false;

  /// The key and cluster the native side was last handed: when the panel changes them, connect() moves the connection.
  String _keyInUse = '';
  String _clusterInUse = '';

  bool get _keysChanged =>
      RemoteAppConfig.realtimeReady &&
      (RemoteAppConfig.pusherKey != _keyInUse || RemoteAppConfig.pusherCluster != _clusterInUse);

  /// True once the native plugin was handed its key: before that it holds no Pusher object, and every call on it ends in a NullPointerException on its side.
  bool _initialized = false;
  bool _signedIn = false;
  bool _connected = false;
  bool _releasedByLifecycle = false;
  bool _lifecycleBound = false;
  Timer? _inactiveTimer;
  Timer? _reconnectTimer;
  int _reconnects = 0;
  bool _gaveUp = false;
  String _lastState = '';

  /// How long the app waits before it asks Pusher for the connection again after Pusher closed it (over its connection or
  /// message limit, error 4004: the library never retries by itself on a 40xx close); doubles up to ten times. A test shortens it.
  static Duration reconnectBase = const Duration(seconds: 30);

  /// Attempts after which the app stops asking by itself (a refusal that never ends: wrong key, connection limit) until the app
  /// is resumed or `connect()` is called again.
  static int maxReconnects = 30;
  static const Duration _maxReconnectDelay = Duration(minutes: 5);
  static Random _jitter = Random();

  /// Retry of a channel whose authorization failed: the first wait, and the attempts before it waits for the next connection.
  static Duration authRetryBase = const Duration(seconds: 2);
  static int authMaxRetries = 8;

  /// The most authorization requests (channels and user) one connection sends per [authWindow].
  static int authBudget = 90;
  static Duration authWindow = const Duration(minutes: 1);

  /// Of [authBudget], the requests kept for the user sign-in, which channels can never take.
  static int authSignInReserve = 10;

  /// After [authMaxRetries] a failed channel is still tried, this slowly, as long as the connection is up.
  static Duration authSlowRetry = const Duration(minutes: 2);

  /// How long a subscribed channel may take to report it joined before it is subscribed again.
  static Duration authJoinTimeout = const Duration(seconds: 15);

  /// Channels that come back one after the other are caught up once: this long after the last one (at most [authCatchUpMax] after the first).
  static Duration authCatchUpDebounce = const Duration(seconds: 2);
  static Duration authCatchUpMax = const Duration(seconds: 30);

  /// Channels still waiting to be subscribed again, and whether a retry is armed (what a test looks at).
  @visibleForTesting
  int get authRetryBacklog => _authFailures.length;

  @visibleForTesting
  bool get authRetryArmed => _authPump != null;

  static const Duration _maxAuthRetryDelay = Duration(minutes: 2);

  /// The wait before retry number [attempt] (from 0) of a failed channel authorization: doubling, capped, spread over its upper half.
  @visibleForTesting
  static Duration authRetryDelay(int attempt) {
    final factor = attempt > 6 ? 6 : attempt;
    final raw = authRetryBase * (1 << factor);
    final capped = raw > _maxAuthRetryDelay ? _maxAuthRetryDelay : raw;
    return capped * (0.5 + _jitter.nextDouble() * 0.5);
  }

  @visibleForTesting
  static set jitterSource(Random value) => _jitter = value;

  /// The wait before attempt number [attempt] (from 0): doubling, capped, and spread over its upper half so clients that
  /// lost the connection together do not all come back at the same moment.
  @visibleForTesting
  static Duration reconnectDelay(int attempt) {
    final factor = attempt > 10 ? 10 : attempt;
    final raw = reconnectBase * (1 << factor);
    final capped = raw > _maxReconnectDelay ? _maxReconnectDelay : raw;
    return capped * (0.5 + _jitter.nextDouble() * 0.5);
  }

  @override
  Stream<RealtimeEvent> get events => _all.stream;

  @override
  Stream<bool> get connection => _connection.stream;

  @override
  Stream<void> get onConnectionEstablished => _established.stream;

  @override
  Stream<WatchlistChange> get watchlist => _watchlist.stream;

  @override
  Future<String?> get socketId async => _started ? _port.socketId() : null;

  @override
  Future<void> signIn() async {
    if (!_started || BanService.realtimeStopped) return;
    _signInRetry?.cancel();
    _signInRetry = null;
    _signingIn = true;
    try {
      final socket = await _port.socketId();
      if (socket == null) throw StateError('no socket id to sign in with');
      if (!_takeAuthSlot(forSignIn: true)) throw StateError('authorization budget spent');
      _readyUserAuth = _wellFormed(await _userAuthorizer(socket));
      await _port.signIn();
      _signInFailures = 0;
      _signingIn = false;
    } catch (e, st) {
      _signingIn = false;
      _readyUserAuth = null;
      if (BanService.isAuthBanRefusal(e)) {
        unawaited(disconnect());
      } else {
        _report('signin', e, st);
        _scheduleSignInRetry();
      }
    }
  }

  /// The native library takes anything but `auth` and `user_data` as a fault of its own and ends the app on its event thread, so
  /// the answer is asked for here, where a refusal (429 under load, 401, 500, a half answer) can be caught, and the native
  /// side is only asked to sign in once an answer it can use is in hand.
  static Map<String, dynamic> _wellFormed(Map<String, dynamic> answer) {
    final auth = answer['auth'];
    final data = answer['user_data'];
    if (auth is! String || auth.isEmpty || data is! String || data.isEmpty) {
      throw StateError('user authentication answer lacks auth or user_data');
    }
    return answer;
  }

  /// Overridable so a test does not wait the real seconds.
  static Duration signInRetryBase = const Duration(seconds: 10);
  Timer? _signInRetry;
  int _signInFailures = 0;
  Map<String, dynamic>? _readyUserAuth;
  bool _signingIn = false;

  void _scheduleSignInRetry() {
    if (!_started || _signInRetry != null) return;
    final factor = _signInFailures > 5 ? 5 : _signInFailures;
    _signInFailures++;
    _signInRetry = Timer(signInRetryBase * (1 << factor), () {
      _signInRetry = null;
      if (_started && _connected) unawaited(signIn());
    });
  }

  @override
  Future<void> trigger(String channel, String event, Map<String, dynamic> data) async {
    if (!event.startsWith('client-')) {
      throw ArgumentError.value(event, 'event', 'a client event name starts with client-');
    }
    if (channel.startsWith('private-encrypted-') ||
        !(channel.startsWith('private-') || channel.startsWith('presence-'))) {
      throw ArgumentError.value(channel, 'channel', 'client events go on private- or presence- channels (not encrypted ones)');
    }
    if (!_started || !_connected) throw StateError('no realtime connection to send on');
    try {
      await _port.trigger(channel, event, jsonEncode(data));
    } catch (e, st) {
      // The native side answers an error when the channel is not subscribed (yet): a lost typing signal, not a failure for the caller.
      _report('trigger/$channel', e, st);
    }
  }

  @override
  Future<void> connect() async {
    if (_started && !BanService.realtimeStopped && _keysChanged) {
      // Released by the background: the return to the foreground moves it (didChangeAppLifecycleState).
      if (!_releasedByLifecycle) await _rekey();
      return;
    }
    if (_started && _gaveUp && !BanService.realtimeStopped) {
      _resumeReconnects();
      return;
    }
    if (_started || BanService.realtimeStopped) return;
    if (!RemoteAppConfig.realtimeReady) return;
    _started = true;
    if (!_lifecycleBound) {
      WidgetsBinding.instance.addObserver(this);
      _lifecycleBound = true;
    }
    try {
      await _initPort();
      await _port.connect();
      for (final channel in List.of(_channels.keys)) {
        unawaited(_subscribeNow(channel));
      }
    } catch (e, st) {
      _started = false;
      _report('connect', e, st);
      await disconnect();
      rethrow;
    }
  }

  Future<void> _initPort() {
    _initialized = true;
    _keyInUse = RemoteAppConfig.pusherKey;
    _clusterInUse = RemoteAppConfig.pusherCluster;
    return _port.init(
      apiKey: _keyInUse,
      cluster: _clusterInUse,
      onConnectionState: _onConnectionState,
      onError: _onError,
      onEvent: _onEvent,
      onSubscriptionError: (message, error) =>
          Methods.logBreadcrumb('[Realtime] subscription failed: $message'),
      onAuthorizer: _onAuthorize,
      onUserAuthentication: _onUserAuthenticate,
      onUserEvent: _onUserEvent,
      onMemberAdded: (channel, id, info) => _onMember('pusher:member_added', channel, id, info),
      onMemberRemoved: (channel, id, info) => _onMember('pusher:member_removed', channel, id, info),
    );
  }

  /// The panel's Key or Cluster changed while this connection was started (it opened with the cached keys of the last run):
  /// the native side is handed the new ones (its init drops the old connection), and every channel is joined again on the
  /// new connection. The followers keep their streams, and the user signs in again once it is up.
  Future<void> _rekey() async {
    _signedIn = false;
    _reconnectTimer?.cancel();
    _reconnectTimer = null;
    _reconnects = 0;
    _gaveUp = false;
    _signInRetry?.cancel();
    _signInRetry = null;
    _signInFailures = 0;
    _readyUserAuth = null;
    _forgetAuthFailures();
    _authStamps.clear();
    _authPausedUntil = null;
    _setConnected(false);
    try {
      await _initPort();
      await _port.connect();
      for (final channel in List.of(_channels.keys)) {
        unawaited(_subscribeNow(channel));
      }
    } catch (e, st) {
      _report('rekey', e, st);
      _scheduleReconnect();
    }
  }

  @override
  Future<void> disconnect() async {
    _started = false;
    _signedIn = false;
    _releasedByLifecycle = false;
    _inactiveTimer?.cancel();
    _inactiveTimer = null;
    _reconnectTimer?.cancel();
    _reconnectTimer = null;
    _signInRetry?.cancel();
    _signInRetry = null;
    _signInFailures = 0;
    _readyUserAuth = null;
    _reconnects = 0;
    _gaveUp = false;
    _forgetAuthFailures();
    _authStamps.clear();
    _authPausedUntil = null;
    if (_lifecycleBound) {
      WidgetsBinding.instance.removeObserver(this);
      _lifecycleBound = false;
    }
    final open = List.of(_channels.entries);
    _channels.clear();
    _refused.clear();
    for (final entry in open) {
      try {
        if (_initialized) await _port.unsubscribe(entry.key);
      } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'PusherTransport.disconnect.unsubscribe'); }
      await entry.value.close();
    }
    try {
      if (_initialized) await _port.disconnect();
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'PusherTransport.disconnect.port'); }
    _setConnected(false);
  }

  @override
  Stream<RealtimeEvent> subscribe(String channel) {
    var controller = _channels[channel];
    if (controller == null) {
      controller = StreamController<RealtimeEvent>.broadcast();
      _channels[channel] = controller;
      if (_started) unawaited(_subscribeNow(channel));
    }
    return controller.stream;
  }

  @override
  Future<void> unsubscribe(String channel) async {
    _refused.remove(channel);
    _forgetAuthFailure(channel);
    final controller = _channels.remove(channel);
    if (controller == null) return;
    try {
      if (_started) await _port.unsubscribe(channel);
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'PusherTransport.unsubscribe'); }
    await controller.close();
  }

  Future<void> _subscribeNow(String channel) async {
    _armJoinWatch(channel);
    try {
      await _port.subscribe(channel);
    } catch (e, st) {
      _report('subscribe/$channel', e, st);
    }
  }

  // --- Pusher callbacks ------------------------------------------------------

  /// The library's own events a follower is told about: a channel joined (a presence channel with its members).
  /// Everything else of its bookkeeping (subscription count, ...) is not ours.
  static const _passedOn = {'pusher:subscription_succeeded'};

  void _onEvent(PusherEvent event) {
    dynamic payload = _decode(event.data);
    if (event.eventName.startsWith('pusher:')) {
      if (!_passedOn.contains(event.eventName)) return;
      _onJoined(event.channelName);
      payload = {'members': _membersOf(payload)};
    }
    _emit(RealtimeEvent(channel: event.channelName, event: event.eventName, payload: payload));
  }

  void _emit(RealtimeEvent message) {
    final controller = _channels[message.channel];
    if (controller != null && !controller.isClosed) controller.add(message);
    if (!_all.isClosed) _all.add(message);
  }

  /// A presence channel's answer to joining carries `presence: {count, ids, hash: {id: info}}`; the members as
  /// `[{id, info}]`. A channel that is not a presence one has none.
  static List<Map<String, dynamic>> _membersOf(dynamic payload) {
    final presence = payload is Map ? payload['presence'] : null;
    final hash = presence is Map ? presence['hash'] : null;
    if (hash is! Map) return const [];
    return [
      for (final entry in hash.entries) {'id': '${entry.key}', 'info': entry.value},
    ];
  }

  void _onMember(String name, String channel, String id, dynamic info) {
    _emit(RealtimeEvent(
      channel: channel,
      event: name,
      payload: name == 'pusher:member_removed' ? {'id': id} : {'id': id, 'info': _decode(info)},
    ));
  }

  /// Everything the server sends to the signed-in user: the watchlist's online/offline changes arrive as
  /// `pusher_internal:watchlist_events` with `{events: [{name: online|offline, user_ids: [...]}]}`.
  void _onUserEvent(String eventName, dynamic data) {
    if (eventName != 'pusher_internal:watchlist_events' && eventName != 'pusher:watchlist_events') return;
    final body = _decode(data);
    final events = body is Map ? body['events'] : null;
    if (events is! List) return;
    for (final item in events) {
      if (item is! Map) continue;
      final name = item['name'];
      final ids = item['user_ids'];
      if ((name != 'online' && name != 'offline') || ids is! List) continue;
      for (final id in ids) {
        final change = WatchlistChange(userId: '$id', online: name == 'online');
        if (!_watchlist.isClosed) _watchlist.add(change);
        _emit(RealtimeEvent(channel: watchlistChannel, event: name as String, payload: {'user_id': '$id'}));
      }
    }
  }

  /// The data of an event is the JSON text the server broadcast.
  static dynamic _decode(dynamic data) {
    if (data is! String) return data;
    try {
      return jsonDecode(data);
    } catch (_) {
      return data;
    }
  }

  void _onConnectionState(String current, String previous) {
    final up = current == 'CONNECTED';
    _lastState = current;
    _setConnected(up);
    if (up) {
      _reconnects = 0;
      _gaveUp = false;
      _reconnectTimer?.cancel();
      _reconnectTimer = null;
      _rearmAuthRetries();
      for (final channel in _channels.keys) {
        _armJoinWatch(channel);
      }
      unawaited(_afterConnected());
    } else {
      _joined.clear();
      _cancelJoinWatches();
    }
    if (current != 'DISCONNECTED' || !_started || _releasedByLifecycle) return;
    // The connection fell by itself. With a ban already known, the server
    // closed it for that ban: stay down (the banned screen is up).
    if (BanService.onConnectionLost()) {
      unawaited(disconnect());
      return;
    }
    _scheduleReconnect();
  }

  void _scheduleReconnect() {
    if (_reconnectTimer != null || !_started) return;
    if (_reconnects >= maxReconnects) {
      _gaveUp = true;
      return;
    }
    _reconnectTimer = Timer(reconnectDelay(_reconnects), () {
      _reconnectTimer = null;
      if (!_started || _connected || _releasedByLifecycle || BanService.realtimeStopped || _lastState != 'DISCONNECTED') return;
      _reconnects++;
      unawaited(_reopen());
    });
  }

  /// The user is signed in once per connection object (a connection the app closed on going to the background is a new one, so
  /// it signs in again; a plain reconnect of the same one does not repeat it), then every
  /// `CONNECTED` is announced so followers can catch up.
  Future<void> _afterConnected() async {
    if (!_started) return;
    if (!_signedIn) {
      _signedIn = true;
      await signIn();
    }
    if (_started && !_established.isClosed) _established.add(null);
  }

  void _setConnected(bool up) {
    if (_connected == up) return;
    _connected = up;
    if (!_connection.isClosed) _connection.add(up);
  }

  void _onError(String message, int? code, dynamic error) {
    Methods.logBreadcrumb('[Realtime] error: $message code=$code');
  }

  Future<dynamic> _onAuthorize(String channel, String socketId) async {
    if (BanService.realtimeStopped || _refused.contains(channel)) {
      throw StateError('channel authorization refused for $channel');
    }
    // A channel woken by the retry holds its slot already; any other asks the budget, and not during a Retry-After.
    if (!_tickets.remove(channel) && (_authPaused() > Duration.zero || !_takeAuthSlot())) {
      // Refused here, never sent: the channel waits its turn in the queue (no unsubscribe/subscribe of its own).
      _deferChannel(channel);
      throw StateError('authorization postponed for $channel');
    }
    _authInFlight.add(channel);
    try {
      final answer = await _authorizer(channel, socketId);
      // Answered: the native side goes on to join by itself; the join watch tells if it does not.
      _authDue.remove(channel);
      _schedulePump();
      return answer;
    } catch (e, st) {
      final status = e is DioException ? e.response?.statusCode : null;
      if (BanService.isAuthBanRefusal(e)) {
        // The HTTP layer already opened the banned screen for this response.
        unawaited(disconnect());
      } else if (status == 403) {
        // Not this user's channel, or a restriction: retrying can never succeed.
        _refused.add(channel);
        _forgetAuthFailure(channel);
      } else if (status == 401) {
        // The session ended (the HTTP layer signs out): nothing to ask for any more.
        _forgetAuthFailure(channel);
      } else {
        _report('authorize/$channel', e, st);
        final wait = status == 429 && e is DioException ? NetworkExceptions.retryAfterOf(e.response) : null;
        if (wait != null) {
          final until = DateTime.now().add(wait > _maxRetryAfter ? _maxRetryAfter : wait);
          if (_authPausedUntil == null || until.isAfter(_authPausedUntil!)) _authPausedUntil = until;
        }
        _failChannel(channel);
      }
      rethrow;
    } finally {
      _authInFlight.remove(channel);
    }
  }

  static const Duration _maxRetryAfter = Duration(minutes: 5);

  Duration _authPaused() {
    final left = _authPausedUntil?.difference(DateTime.now());
    return left == null || left.isNegative ? Duration.zero : left;
  }

  /// One request slot of the budget; false when spent. Channels may use what is left after the sign-in's reserve.
  bool _takeAuthSlot({bool forSignIn = false}) {
    if (_channelSlotsLeft(forSignIn: forSignIn) <= 0) return false;
    _authStamps.add(DateTime.now());
    return true;
  }

  int _channelSlotsLeft({bool forSignIn = false}) {
    final now = DateTime.now();
    _authStamps.removeWhere((at) => now.difference(at) >= authWindow);
    return authBudget - (forSignIn ? 0 : authSignInReserve) - _authStamps.length;
  }

  Duration _budgetFreeIn() {
    if (_authStamps.isEmpty) return Duration.zero;
    final free = _authStamps.first.add(authWindow).difference(DateTime.now());
    return free.isNegative ? Duration.zero : free;
  }

  /// A failure of this channel's authorization or join: it is due again after a growing wait with jitter (slow and endless
  /// after [authMaxRetries], while the connection is up).
  void _failChannel(String channel) {
    if (!_started || !_channels.containsKey(channel) || BanService.realtimeStopped) return;
    final failures = (_authFailures[channel] ?? 0) + 1;
    _authFailures[channel] = failures;
    final wait = failures > authMaxRetries
        ? authSlowRetry * (0.5 + _jitter.nextDouble() * 0.5)
        : authRetryDelay(failures - 1);
    _authDue[channel] = DateTime.now().add(wait);
    _schedulePump();
  }

  /// A request of ours that was held back, not a failure of the channel: it is next in the queue, not counted.
  void _deferChannel(String channel) {
    if (!_started || !_channels.containsKey(channel) || BanService.realtimeStopped) return;
    _authFailures.putIfAbsent(channel, () => 0);
    _authDue.putIfAbsent(channel, DateTime.now);
    _schedulePump();
  }

  /// One timer for the whole queue: it wakes at the earliest due channel, no earlier than a Retry-After says, and only
  /// as many channels as there are free request slots; the rest wait for the slots to free up.
  void _schedulePump() {
    _authPump?.cancel();
    _authPump = null;
    if (!_started || !_connected || _releasedByLifecycle || _authDue.isEmpty) return;
    final now = DateTime.now();
    var wait = _authDue.values.reduce((a, b) => a.isBefore(b) ? a : b).difference(now);
    if (wait.isNegative) wait = Duration.zero;
    final paused = _authPaused();
    if (paused > wait) wait = paused + authRetryBase * _jitter.nextDouble();
    if (wait == Duration.zero && _channelSlotsLeft() <= 0) wait = _budgetFreeIn() + const Duration(milliseconds: 1);
    _authPump = Timer(wait, _runPump);
  }

  void _runPump() {
    _authPump = null;
    if (!_started || !_connected || _releasedByLifecycle || BanService.realtimeStopped) return;
    if (_authPaused() == Duration.zero) {
      final now = DateTime.now();
      final due = _authDue.entries.where((e) => !e.value.isAfter(now)).toList()
        ..sort((a, b) => a.value.compareTo(b.value));
      for (final entry in due) {
        if (!_takeAuthSlot()) break;
        _authDue.remove(entry.key);
        _tickets.add(entry.key);
        unawaited(_retryAuth(entry.key));
      }
    }
    _schedulePump();
  }

  Future<void> _retryAuth(String channel) async {
    final controller = _channels[channel];
    if (controller == null || _refused.contains(channel) || !_started || !_connected || _releasedByLifecycle) {
      _tickets.remove(channel);
      return;
    }
    try {
      await _port.unsubscribe(channel);
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'PusherTransport._retryAuth'); }
    // The channel may have been dropped, or dropped and asked for anew, while the native side was answering.
    if (!_started || !identical(_channels[channel], controller)) {
      _tickets.remove(channel);
      return;
    }
    await _subscribeNow(channel);
  }

  /// A new connection (after the background, or the network back) asks again for every channel that was left without one.
  void _rearmAuthRetries() {
    for (final channel in List.of(_authFailures.keys)) {
      _authFailures[channel] = 0;
      _authDue[channel] = DateTime.now().add(authRetryDelay(0));
    }
    _schedulePump();
  }

  /// A channel that was asked for and reports no join in time is a failed one, whatever the authorization said.
  void _armJoinWatch(String channel) {
    if (!_started || !_connected || _releasedByLifecycle || _joined.contains(channel)) return;
    _joinWatch.remove(channel)?.cancel();
    _joinWatch[channel] = Timer(authJoinTimeout, () {
      _joinWatch.remove(channel);
      if (!_started || !_connected || _releasedByLifecycle || _joined.contains(channel)) return;
      if (!_channels.containsKey(channel) || _refused.contains(channel)) return;
      if (_authInFlight.contains(channel) || _tickets.contains(channel)) {
        _armJoinWatch(channel);
      } else if (!_authDue.containsKey(channel)) {
        _failChannel(channel);
      }
    });
  }

  void _cancelJoinWatches() {
    for (final timer in _joinWatch.values) {
      timer.cancel();
    }
    _joinWatch.clear();
  }

  void _onJoined(String channel) {
    final wasFailed = _authFailures.containsKey(channel);
    if (wasFailed) _forgetAuthFailure(channel);
    _joined.add(channel);
    _joinWatch.remove(channel)?.cancel();
    if (!wasFailed) return;
    // The channel was dead for a while. Channels that come back one after the other are caught up once, after the last.
    final now = DateTime.now();
    _catchUpFirst ??= now;
    var wait = authCatchUpDebounce;
    final left = authCatchUpMax - now.difference(_catchUpFirst!);
    if (left < wait) wait = left.isNegative ? Duration.zero : left;
    _catchUp?.cancel();
    _catchUp = Timer(wait, () {
      _catchUp = null;
      _catchUpFirst = null;
      if (_started && !_established.isClosed) _established.add(null);
    });
  }

  void _forgetAuthFailure(String channel) {
    _authFailures.remove(channel);
    _authDue.remove(channel);
    _tickets.remove(channel);
    _joined.remove(channel);
    _joinWatch.remove(channel)?.cancel();
    _schedulePump();
  }

  void _forgetAuthFailures() {
    _authPump?.cancel();
    _authPump = null;
    _catchUp?.cancel();
    _catchUp = null;
    _catchUpFirst = null;
    _cancelJoinWatches();
    _authDue.clear();
    _tickets.clear();
    _authInFlight.clear();
    _joined.clear();
    _authFailures.clear();
  }

  /// Never throws and never answers a shape the native side rejects: an error here ends in a crash of the whole app.
  Future<dynamic> _onUserAuthenticate(String socketId) async {
    if (BanService.realtimeStopped) _readyUserAuth = null;
    final ready = _readyUserAuth;
    if (ready != null) {
      _readyUserAuth = null;
      return ready;
    }
    if (_started && _connected && !_signingIn && _signInRetry == null && !BanService.realtimeStopped) unawaited(signIn());
    return _unusableUserAuth;
  }

  static const Map<String, dynamic> _unusableUserAuth = {'auth': 'unavailable', 'user_data': '{}'};

  /// A test drives the real authorization requests through a factory of its own (the singleton needs the
  /// `API_BASE_URL` build define).
  @visibleForTesting
  static DioFactory? httpClient;

  static Future<Map<String, dynamic>> _authenticateOverHttp(String socketId) async {
    final response = await (httpClient ?? DioFactory()).post(
      '${EndPoints.baseURL}/broadcasting/user-auth',
      data: {'socket_id': socketId},
      options: Options(contentType: Headers.formUrlEncodedContentType),
    );
    final body = response.data;
    if (body is Map) return Map<String, dynamic>.from(body);
    throw StateError('user authentication answer is not an object');
  }

  static Future<Map<String, dynamic>> _authorizeOverHttp(
    String channel,
    String socketId,
  ) async {
    final response = await (httpClient ?? DioFactory()).post(
      '${EndPoints.baseURL}/broadcasting/auth',
      data: {'socket_id': socketId, 'channel_name': channel},
      options: Options(contentType: Headers.formUrlEncodedContentType),
    );
    final body = response.data;
    if (body is Map) return Map<String, dynamic>.from(body);
    throw StateError('channel authorization answer is not an object');
  }

  // --- app lifecycle ---------------------------------------------------------

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (!_started) return;
    switch (state) {
      case AppLifecycleState.resumed:
        _inactiveTimer?.cancel();
        _inactiveTimer = null;
        if (_releasedByLifecycle) {
          _releasedByLifecycle = false;
          _gaveUp = false;
          _reconnects = 0;
          unawaited(_keysChanged ? _rekey() : _reopen());
        } else if (_gaveUp) {
          _resumeReconnects();
        }
      case AppLifecycleState.paused:
      case AppLifecycleState.detached:
        _inactiveTimer?.cancel();
        _inactiveTimer = null;
        _release();
      case AppLifecycleState.inactive:
      case AppLifecycleState.hidden:
        // Transient blips (permission dialogs, the notification shade) pass
        // through here without ever pausing; only a sustained one releases.
        _inactiveTimer ??= Timer(const Duration(seconds: 5), () {
          _inactiveTimer = null;
          if (_started) _release();
        });
    }
  }

  void _resumeReconnects() {
    _gaveUp = false;
    _reconnects = 0;
    unawaited(_reopen());
  }

  void _release() {
    if (_releasedByLifecycle) return;
    _releasedByLifecycle = true;
    // The next connection is a new one: it signs in again, whatever the native library does by itself.
    _signedIn = false;
    _authPump?.cancel();
    _authPump = null;
    _cancelJoinWatches();
    _joined.clear();
    if (_initialized) unawaited(_port.disconnect().catchError((Object _) {}));
  }

  Future<void> _reopen() async {
    if (BanService.realtimeStopped) return;
    try {
      await _port.connect();
    } catch (e, st) {
      _report('reconnect', e, st);
      _scheduleReconnect();
    }
  }

  /// Non-fatal report; logging never throws back into the plugin. A failed request follows the rule of the HTTP layer
  /// ([NetworkCrashRule.needsIssue]): the 503 `realtime_unavailable` of a client whose admin has not set Pusher yet, the phone's network or
  /// a failure the interceptor already recorded stay a log line.
  void _report(String stage, Object error, [StackTrace? stack]) {
    try {
      if (error is DioException && !NetworkCrashRule.needsIssue(error)) {
        Methods.logBreadcrumb('[Realtime] $stage failed: ${NetworkCrashRule.breadcrumbOf(error)}');
        return;
      }
      Methods.logBreadcrumb('[Realtime] $stage failed: $error');
      if (kIsWeb) return; // no Crashlytics on web
      FirebaseCrashlytics.instance.recordError(
        error,
        stack,
        reason: 'realtime/$stage',
        fatal: false,
      );
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'PusherTransport._report'); }
  }
}

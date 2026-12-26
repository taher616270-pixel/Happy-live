import 'dart:async';

import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/app_settings/settings_fetcher.dart';
import 'package:general/src/core/model/my_data_model.dart';
import 'package:general/src/core/realtime/ban_subscription.dart';
import 'package:general/src/core/realtime/ticker_subscription.dart';
import 'package:general/src/core/services/ban_service.dart';
import 'package:general/src/core/network/swallowed.dart';

/// One event the realtime connection delivered: the [channel] it came on, its
/// [event] name and its decoded [payload] (a Map or List when the data was JSON).
class RealtimeEvent {
  const RealtimeEvent({
    required this.channel,
    required this.event,
    required this.payload,
  });

  final String channel;
  final String event;
  final dynamic payload;
}

/// One person coming online or going offline, from the watchlist the server keeps for the signed-in user.
class WatchlistChange {
  const WatchlistChange({required this.userId, required this.online});

  final String userId;
  final bool online;

  @override
  bool operator ==(Object other) =>
      other is WatchlistChange && other.userId == userId && other.online == online;

  @override
  int get hashCode => Object.hash(userId, online);

  @override
  String toString() => 'WatchlistChange($userId, ${online ? 'online' : 'offline'})';
}

/// The channel name the watchlist's online/offline changes come on in [RealtimeLink.events]: one [RealtimeEvent] per
/// user id, event `online` or `offline`, payload `{'user_id': '<id>'}`.
const String watchlistChannel = 'watchlist';

/// The app's realtime connection as the base sees it. Three things: connect,
/// subscribe to a channel by name (a name starting with `private-` is
/// authorized by the server), and receive its events by name. It names no
/// feature; whoever needs a channel subscribes to it.
abstract interface class RealtimeLink {
  /// Every event of every channel subscribed right now.
  Stream<RealtimeEvent> get events;

  /// True while the connection is up. Emits on every change, so a follower
  /// can catch up after a reconnect.
  Stream<bool> get connection;

  /// Fires every time the connection comes up (the first time and after every reconnect), once the user is signed
  /// in on it. A follower that missed events while it was down syncs here.
  Stream<void> get onConnectionEstablished;

  /// The watchlist: who of the people the server watches for this user came online or went offline.
  Stream<WatchlistChange> get watchlist;

  /// This connection's socket id, null while there is none.
  Future<String?> get socketId;

  /// Signs the user in on the connection (what turns the watchlist on). The transport does it by itself after
  /// connecting; calling it again is harmless.
  Future<void> signIn();

  /// Sends a client event: [event] must start with `client-` and [channel] be a subscribed `private-` or `presence-` channel
  /// (the Pusher rules; an encrypted channel cannot carry client events).
  Future<void> trigger(String channel, String event, Map<String, dynamic> data);

  Future<void> connect();

  Future<void> disconnect();

  /// Subscribes to [channel] and returns its events. Subscribing again to a
  /// channel that is already open returns the same stream.
  Stream<RealtimeEvent> subscribe(String channel);

  Future<void> unsubscribe(String channel);
}

class _NoRealtime implements RealtimeLink {
  const _NoRealtime();

  @override
  Stream<RealtimeEvent> get events => const Stream<RealtimeEvent>.empty();

  @override
  Stream<bool> get connection => const Stream<bool>.empty();

  @override
  Stream<void> get onConnectionEstablished => const Stream<void>.empty();

  @override
  Stream<WatchlistChange> get watchlist => const Stream<WatchlistChange>.empty();

  @override
  Future<String?> get socketId async => null;

  @override
  Future<void> signIn() async {}

  @override
  Future<void> trigger(String channel, String event, Map<String, dynamic> data) async {}

  @override
  Future<void> connect() async {}

  @override
  Future<void> disconnect() async {}

  @override
  Stream<RealtimeEvent> subscribe(String channel) =>
      const Stream<RealtimeEvent>.empty();

  @override
  Future<void> unsubscribe(String channel) async {}
}

/// The holder of the connection, plus the hooks a follower registers to follow
/// its life.
abstract final class RealtimeLinks {
  const RealtimeLinks._();

  static const RealtimeLink none = _NoRealtime();

  static RealtimeLink _current = none;

  static final List<void Function()> _prepareHooks = [];
  static final List<void Function()> _startHooks = [];
  static final List<Future<void> Function()> _shutdownHooks = [];

  static Timer? _retry;
  static int _retries = 0;
  static const int _maxRetries = 30;

  /// Overridable so a test does not wait the real two seconds.
  static Duration retryEvery = const Duration(seconds: 2);

  static bool get available => !identical(_current, none);

  static RealtimeLink get current => _current;

  static Stream<RealtimeEvent> get events => _current.events;

  static void provide(RealtimeLink link) => _current = link;

  static Stream<RealtimeEvent> subscribe(String channel) =>
      _current.subscribe(channel);

  static Future<void> unsubscribe(String channel) =>
      _current.unsubscribe(channel);

  /// Runs just before the connection is opened, so a follower can take its
  /// place on it before the first event can arrive.
  static void onPrepare(void Function() hook) {
    if (!_prepareHooks.contains(hook)) _prepareHooks.add(hook);
  }

  /// Runs after the connection is started (the signed-in user is known).
  static void onStart(void Function() hook) {
    if (!_startHooks.contains(hook)) _startHooks.add(hook);
  }

  /// Runs on a full teardown (the account changes), after the connection stops.
  static void onShutdown(Future<void> Function() hook) {
    if (!_shutdownHooks.contains(hook)) _shutdownHooks.add(hook);
  }

  /// Opens the connection (in the background) and tells every follower.
  /// Never throws.
  static Future<void> start() async {
    for (final hook in List.of(_prepareHooks)) {
      try {
        hook();
      } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'RealtimeLinks.start.prepareHook'); }
    }
    // The connection comes up in the background, like the caller always
    // expected: a slow or refused socket never holds the screen.
    _retry?.cancel();
    _retries = 0;
    _failures = 0;
    _wanted = true;
    _watchConfig();
    // The keys must not depend on my-data having carried the settings request (it is skipped when
    // my-data is already loaded, and lost when it fails): ask here too until an answer is applied.
    if (!RemoteAppConfig.settingsAnswered) SettingsFetcher.request();
    unawaited(_open());
    for (final hook in List.of(_startHooks)) {
      try {
        hook();
      } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'RealtimeLinks.start.startHook'); }
    }
  }

  /// Waits (bounded) for the signed-in user and the connection keys, then
  /// connects and takes the base's own channels. Both arrive asynchronously
  /// after sign-in (my-data, /config/settings), so the first call can win the race.
  static Future<void> _open() async {
    _retry = null;
    if (_opening) return;
    if (!available || BanService.realtimeStopped) return;
    final userId = MyDataModel.getInstance().id;
    if (userId == null || userId == 0 || !RemoteAppConfig.realtimeReady) {
      if (_retries >= _maxRetries) return;
      _retries++;
      _retry = Timer(retryEvery, () => unawaited(_open()));
      return;
    }
    _opening = true;
    final keys = RemoteAppConfig.realtimeKeys;
    try {
      await _current.connect();
      BanSubscription.attach(_current, userId);
      TickerSubscription.attach(_current);
      _up = true;
      // Other keys came while it was opening (the cached ones were old): connect() moves the connection to them.
      if (RemoteAppConfig.realtimeKeys != keys) unawaited(_current.connect().catchError((Object _) {}));
    } catch (_) {
      if (_failures >= _maxRetries) return;
      _failures++;
      _retry = Timer(retryEvery * 15, () => unawaited(_open()));
    } finally {
      _opening = false;
    }
  }

  static bool _wanted = false;
  static bool _opening = false;
  static bool _up = false;
  static bool _watching = false;

  /// The keys can arrive after [start] gave up waiting (a slow or failed
  /// settings request): when they turn ready, a connection somebody asked for
  /// opens by itself.
  static void _watchConfig() {
    if (_watching) return;
    _watching = true;
    RemoteAppConfig.realtimeListenable.addListener(() {
      if (RemoteAppConfig.realtimeListenable.value != true) return;
      if (!_wanted || _opening) return;
      if (_up) {
        // Already opened once: the transport may have given up since; connect() resumes it (a no-op when it is running).
        unawaited(_current.connect().catchError((Object _) {}));
        return;
      }
      _retry?.cancel();
      _retries = 0;
      unawaited(_open());
    });
    // The panel's Key or Cluster changed while the connection is open (it opened with the cached keys of the last run):
    // connect() closes it and opens it again with the new ones; the channels stay.
    RemoteAppConfig.realtimeKeysListenable.addListener(() {
      if (!_wanted || !_up || _opening || RemoteAppConfig.realtimeKeys.isEmpty) return;
      unawaited(_current.connect().catchError((Object _) {}));
    });
  }

  static int _failures = 0;

  /// Closes the connection only (logout of one screen's flow).
  static Future<void> stop() async {
    _retry?.cancel();
    _retry = null;
    _wanted = false;
    _up = false;
    SettingsFetcher.reset();
    BanSubscription.detach();
    TickerSubscription.detach();
    try {
      await _current.disconnect();
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'RealtimeLinks.stop'); }
  }

  /// Closes the connection and runs every follower's teardown.
  static Future<void> shutdown() async {
    await stop();
    for (final hook in List.of(_shutdownHooks)) {
      try {
        await hook();
      } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'RealtimeLinks.shutdown'); }
    }
  }

  static void clear() {
    _retry?.cancel();
    _retry = null;
    _wanted = false;
    _up = false;
    _opening = false;
    SettingsFetcher.reset();
    BanSubscription.detach();
    TickerSubscription.detach();
    _current = none;
    _prepareHooks.clear();
    _startHooks.clear();
    _shutdownHooks.clear();
  }
}

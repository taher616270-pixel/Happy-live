import 'dart:async';
import 'dart:math';

import 'package:dio/dio.dart';
import 'package:flutter/widgets.dart' show AppLifecycleState;
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/realtime/pusher_transport.dart';
import 'package:general/src/core/services/ban_service.dart';
import 'package:pusher_channels_flutter/pusher_channels_flutter.dart';

class _Port implements PusherPort {
  final log = <String>[];
  late void Function(String, String) state;
  late void Function(PusherEvent) event;
  late Future<dynamic> Function(String, String) authorize;

  /// Simulates the native side: a subscribe asks for the authorization, and joins when it is given.
  bool native = false;
  bool joins = true;

  @override
  Future<void> init({
    required String apiKey,
    required String cluster,
    required void Function(String current, String previous) onConnectionState,
    required void Function(String message, int? code, dynamic error) onError,
    required void Function(PusherEvent event) onEvent,
    required void Function(String message, dynamic error) onSubscriptionError,
    required Future<dynamic> Function(String channel, String socketId) onAuthorizer,
    required Future<dynamic> Function(String socketId) onUserAuthentication,
    required void Function(String event, dynamic data) onUserEvent,
    required void Function(String channel, String id, dynamic info) onMemberAdded,
    required void Function(String channel, String id, dynamic info) onMemberRemoved,
  }) async {
    state = onConnectionState;
    event = onEvent;
    authorize = onAuthorizer;
  }

  @override
  Future<void> connect() async => log.add('connect');

  @override
  Future<void> disconnect() async => log.add('disconnect');

  @override
  Future<void> subscribe(String channel) async {
    log.add('subscribe $channel');
    if (!native) return;
    unawaited(authorize(channel, 's').then((_) {
      if (joins) event(PusherEvent(channelName: channel, eventName: 'pusher:subscription_succeeded', data: '{}'));
    }).catchError((Object _) {}));
  }

  @override
  Future<void> unsubscribe(String channel) async {
    log.add('unsubscribe $channel');
    final hold = holdNextUnsubscribe;
    holdNextUnsubscribe = null;
    if (hold != null) await hold.future;
  }

  /// Makes the next unsubscribe answer late (the native side is slow).
  Completer<void>? holdNextUnsubscribe;

  @override
  Future<void> signIn() async => log.add('signin');

  @override
  Future<void> trigger(String channel, String event, String data) async {}

  @override
  Future<String?> socketId() async => '1.2';

  int count(String entry) => log.where((l) => l == entry).length;
}

class _Fixed implements Random {
  @override
  double nextDouble() => 1.0;
  @override
  bool nextBool() => false;
  @override
  int nextInt(int max) => 0;
}

DioException _http(int status, {String? retryAfter}) => DioException(
      requestOptions: RequestOptions(path: '/broadcasting/auth'),
      response: Response(
        requestOptions: RequestOptions(path: '/broadcasting/auth'),
        statusCode: status,
        data: {'message': 'x'},
        headers: Headers.fromMap({
          if (retryAfter != null) 'retry-after': [retryAfter],
        }),
      ),
    );

DioException _timeout() => DioException(
      requestOptions: RequestOptions(path: '/broadcasting/auth'),
      type: DioExceptionType.receiveTimeout,
    );

Future<void> _wait(int ms) => Future<void>.delayed(Duration(milliseconds: ms));

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  const channel = 'private-user.5';
  late _Port port;
  late PusherTransport transport;
  late Future<Map<String, dynamic>> Function(String, String) auth;
  var authCalls = 0;
  var userAuthCalls = 0;

  Future<void> up() async {
    await transport.connect();
    port.state('CONNECTED', 'CONNECTING');
    await _wait(1);
  }

  /// What the native side does for a subscribe: it asks for the authorization.
  Future<void> nativeAsks() async {
    try {
      await port.authorize(channel, 's');
    } catch (_) {}
  }

  setUp(() {
    RemoteAppConfig.pusherKey = 'k';
    RemoteAppConfig.pusherCluster = 'eu';
    RemoteAppConfig.realtimeEnabled = true;
    BanService.clear();
    authCalls = 0;
    userAuthCalls = 0;
    PusherTransport.authSignInReserve = 0;
    PusherTransport.authSlowRetry = const Duration(minutes: 2);
    PusherTransport.authJoinTimeout = const Duration(minutes: 5);
    PusherTransport.authCatchUpDebounce = const Duration(milliseconds: 60);
    PusherTransport.authCatchUpMax = const Duration(seconds: 2);
    PusherTransport.authRetryBase = const Duration(milliseconds: 20);
    PusherTransport.authMaxRetries = 8;
    PusherTransport.authBudget = 90;
    PusherTransport.authWindow = const Duration(minutes: 1);
    PusherTransport.jitterSource = Random(1);
    port = _Port();
    auth = (c, s) async {
      authCalls++;
      return {'auth': 'k:sig'};
    };
    transport = PusherTransport(
      port: port,
      authorizer: (c, s) => auth(c, s),
      userAuthorizer: (s) async {
        userAuthCalls++;
        return {'auth': 'k:u', 'user_data': '{"id":"5"}'};
      },
    );
  });

  tearDown(() async {
    await transport.disconnect();
    BanService.clear();
    PusherTransport.jitterSource = Random();
    RemoteAppConfig.pusherKey = '';
    RemoteAppConfig.pusherCluster = '';
    RemoteAppConfig.realtimeEnabled = false;
  });

  test('a channel whose authorization timed out is subscribed again by itself', () async {
    var first = true;
    auth = (c, s) async {
      authCalls++;
      if (first) {
        first = false;
        throw _timeout();
      }
      return {'auth': 'k:sig'};
    };
    transport.subscribe(channel);
    await up();
    await nativeAsks();
    await _wait(150);
    expect(port.count('subscribe $channel'), 2, reason: 'the retry asks the native side again');
    expect(port.log, contains('unsubscribe $channel'), reason: 'a failed channel is dropped before it is asked again');
  });

  test('a 429 with Retry-After is not retried before that wait', () async {
    auth = (c, s) async => throw _http(429, retryAfter: '1');
    transport.subscribe(channel);
    await up();
    await nativeAsks();
    await _wait(600);
    expect(port.count('subscribe $channel'), 1, reason: 'the server asked for one second');
    await _wait(1100);
    expect(port.count('subscribe $channel'), greaterThan(1));
  });

  test('401 and 403 are never retried', () async {
    for (final status in [401, 403]) {
      port.log.clear();
      auth = (c, s) async => throw _http(status);
      transport.subscribe(channel);
      await up();
      await nativeAsks();
      await _wait(150);
      expect(port.count('subscribe $channel'), 1, reason: '$status');
      await transport.disconnect();
    }
  });

  test('signing out (disconnect) cancels a retry that is waiting', () async {
    PusherTransport.authRetryBase = const Duration(milliseconds: 80);
    auth = (c, s) async => throw _timeout();
    transport.subscribe(channel);
    await up();
    await nativeAsks();
    await transport.disconnect();
    await _wait(250);
    expect(port.count('subscribe $channel'), 1);
    expect(port.count('connect'), 1);
  });

  test('the wait doubles with each failure, spread over its upper half, and capped', () {
    PusherTransport.authRetryBase = const Duration(seconds: 2);
    PusherTransport.jitterSource = _Fixed();
    expect(PusherTransport.authRetryDelay(0), const Duration(seconds: 2));
    expect(PusherTransport.authRetryDelay(1), const Duration(seconds: 4));
    expect(PusherTransport.authRetryDelay(3), const Duration(seconds: 16));
    expect(PusherTransport.authRetryDelay(40), const Duration(minutes: 2));
  });

  test('after the attempt limit the channel is still tried, slowly, while the connection is up', () async {
    PusherTransport.authMaxRetries = 2;
    PusherTransport.authSlowRetry = const Duration(milliseconds: 100);
    auth = (c, s) async {
      authCalls++;
      throw _timeout();
    };
    port.native = true;
    port.joins = false;
    transport.subscribe(channel);
    await up();
    await _wait(500);
    final early = port.count('subscribe $channel');
    await _wait(700);
    expect(port.count('subscribe $channel'), greaterThan(early + 3), reason: 'it never dies while the connection is up');
    expect(port.count('subscribe $channel'), lessThan(early + 12), reason: 'and it stays slow');
  });

  test('exactly the channel share of the budget reaches the server per window, the rest of it is kept for sign-in', () async {
    PusherTransport.authBudget = 4;
    PusherTransport.authSignInReserve = 1;
    PusherTransport.authWindow = const Duration(seconds: 30);
    auth = (c, s) async {
      authCalls++;
      throw _timeout();
    };
    transport.subscribe(channel);
    await up();
    for (var i = 0; i < 10; i++) {
      await nativeAsks();
    }
    expect(authCalls, 2, reason: 'budget 4, minus the reserve of 1, minus the sign-in request already sent');
  });

  test('a channel storm cannot starve the sign-in', () async {
    PusherTransport.authBudget = 4;
    PusherTransport.authSignInReserve = 2;
    PusherTransport.authWindow = const Duration(seconds: 30);
    auth = (c, s) async {
      authCalls++;
      throw _timeout();
    };
    await transport.connect();
    for (var i = 0; i < 8; i++) {
      transport.subscribe('private-chat.$i');
      try {
        await port.authorize('private-chat.$i', 's');
      } catch (_) {}
    }
    expect(authCalls, 2);
    port.state('CONNECTED', 'CONNECTING');
    await _wait(30);
    expect(userAuthCalls, 1, reason: 'the sign-in has its own share');
    expect(port.log, contains('signin'));
  });

  test('a channel refused by our own budget waits its turn: no unsubscribe/subscribe churn', () async {
    PusherTransport.authBudget = 6;
    PusherTransport.authSignInReserve = 1;
    PusherTransport.authWindow = const Duration(milliseconds: 300);
    auth = (c, s) async {
      authCalls++;
      throw _timeout();
    };
    port.native = true;
    port.joins = false;
    for (var i = 0; i < 20; i++) {
      transport.subscribe('private-chat.$i');
    }
    await up();
    await _wait(1300);
    expect(authCalls, greaterThan(5));
    expect(authCalls, lessThanOrEqualTo(5 * 5), reason: '5 channel slots per 300ms window, at most 5 windows in the run');
    expect(port.log.where((l) => l.startsWith('unsubscribe')).length, lessThanOrEqualTo(authCalls + 2),
        reason: 'a channel is only woken when a request slot is free for it');
  });

  test('during a Retry-After a new channel asks nothing of the server', () async {
    auth = (c, s) async {
      authCalls++;
      throw _http(429, retryAfter: '1');
    };
    transport.subscribe(channel);
    await up();
    await nativeAsks();
    expect(authCalls, 1);
    transport.subscribe('private-chat.9');
    try {
      await port.authorize('private-chat.9', 's');
    } catch (_) {}
    expect(authCalls, 1, reason: 'the pause holds for every channel');
  });

  test('a 403 after an earlier failure leaves nothing waiting', () async {
    auth = (c, s) async => throw _timeout();
    transport.subscribe(channel);
    await up();
    await nativeAsks();
    expect(transport.authRetryBacklog, 1);
    auth = (c, s) async => throw _http(403);
    await nativeAsks();
    expect(transport.authRetryBacklog, 0);
    expect(transport.authRetryArmed, isFalse);
  });

  test('signing out leaves no failed channel or timer behind', () async {
    PusherTransport.authRetryBase = const Duration(seconds: 5);
    auth = (c, s) async => throw _timeout();
    transport.subscribe(channel);
    await up();
    await nativeAsks();
    expect(transport.authRetryBacklog, 1);
    expect(transport.authRetryArmed, isTrue);
    await transport.disconnect();
    expect(transport.authRetryBacklog, 0);
    expect(transport.authRetryArmed, isFalse);
  });

  test('a session after a sign-out starts with an empty queue', () async {
    PusherTransport.authRetryBase = const Duration(milliseconds: 100);
    auth = (c, s) async => throw _timeout();
    transport.subscribe(channel);
    await up();
    await nativeAsks();
    expect(transport.authRetryBacklog, 1);
    await transport.disconnect();

    await up();
    expect(transport.authRetryBacklog, 0);
    expect(transport.authRetryArmed, isFalse, reason: 'nothing of the old session is waiting');
    await _wait(300);
    expect(port.count('subscribe $channel'), 1, reason: 'a channel of the old session is not asked for again');
  });

  test('a channel dropped and asked for anew while its retry is answering is subscribed once', () async {
    auth = (c, s) async => throw _timeout();
    transport.subscribe(channel);
    await up();
    await nativeAsks();
    port.holdNextUnsubscribe = Completer<void>();
    final hold = port.holdNextUnsubscribe!;
    for (var i = 0; i < 40 && port.count('unsubscribe $channel') == 0; i++) {
      await _wait(10);
    }
    expect(port.count('unsubscribe $channel'), 1, reason: 'the retry is in the middle of its unsubscribe');
    await transport.unsubscribe(channel);
    transport.subscribe(channel);
    expect(port.count('subscribe $channel'), 2);
    hold.complete();
    await _wait(100);
    expect(port.count('subscribe $channel'), 2, reason: 'the retry of the old channel does not subscribe a second time');
  });

  test('a channel that authorizes but never reports it joined is subscribed again', () async {
    PusherTransport.authJoinTimeout = const Duration(milliseconds: 80);
    port.native = true;
    port.joins = false;
    transport.subscribe(channel);
    await up();
    await _wait(60);
    expect(port.count('subscribe $channel'), 1);
    await _wait(250);
    expect(port.count('subscribe $channel'), greaterThan(1), reason: 'the authorization worked but the join never came');

    port.joins = true;
    await _wait(400);
    final settled = port.count('subscribe $channel');
    await _wait(300);
    expect(port.count('subscribe $channel'), settled, reason: 'joined: no more asking');
  });

  test('ten channels that come back together are caught up once, not ten times', () async {
    var ok = false;
    auth = (c, s) async {
      authCalls++;
      if (!ok) throw _timeout();
      return {'auth': 'k:sig'};
    };
    port.native = true;
    var established = 0;
    transport.onConnectionEstablished.listen((_) => established++);
    for (var i = 0; i < 10; i++) {
      transport.subscribe('private-chat.$i');
    }
    await up();
    await _wait(30);
    expect(established, 1);
    expect(transport.authRetryBacklog, 10);
    ok = true;
    await _wait(900);
    expect(transport.authRetryBacklog, 0, reason: 'all ten are back');
    expect(established, 2, reason: 'the connection, plus one catch-up for the whole batch');
  });

  test('background then foreground: no retry while released, then the failed channel and a single catch-up', () async {
    PusherTransport.authRetryBase = const Duration(milliseconds: 60);
    var ok = false;
    auth = (c, s) async {
      authCalls++;
      if (!ok) throw _timeout();
      return {'auth': 'k:sig'};
    };
    var established = 0;
    transport.onConnectionEstablished.listen((_) => established++);
    transport.subscribe(channel);
    await up();
    await nativeAsks();
    expect(established, 1);

    transport.didChangeAppLifecycleState(AppLifecycleState.paused);
    port.state('DISCONNECTED', 'CONNECTED');
    expect(transport.authRetryArmed, isFalse, reason: 'the release stops the queue at once');
    await _wait(200);
    expect(port.count('subscribe $channel'), 1, reason: 'nothing is asked while released');
    expect(transport.authRetryArmed, isFalse, reason: 'no timer survives the release');

    ok = true;
    transport.didChangeAppLifecycleState(AppLifecycleState.resumed);
    expect(port.count('connect'), 2);
    port.state('CONNECTED', 'CONNECTING');
    await _wait(1);
    expect(established, 2, reason: 'the connection is announced once');
    await _wait(250);
    expect(port.count('subscribe $channel'), 2, reason: 'the failed channel comes back on the new connection');
    await nativeAsks();
    port.event(PusherEvent(channelName: channel, eventName: 'pusher:subscription_succeeded', data: '{}'));
    await _wait(200);
    expect(established, 3, reason: 'one more catch-up covers what the dead channel missed');

    port.state('CONNECTED', 'CONNECTED');
    await _wait(5);
    await _wait(200);
    expect(port.count('subscribe $channel'), 2, reason: 'recovered: nothing more is asked');
  });
}

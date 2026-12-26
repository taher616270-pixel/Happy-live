import 'dart:convert';
import 'dart:math';

import 'package:dio/dio.dart';
import 'package:flutter/widgets.dart' show AppLifecycleState, SizedBox;
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/base/active_sessions.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/base/strip_queue.dart';
import 'package:general/src/core/realtime/ban_subscription.dart';
import 'package:general/src/core/realtime/pusher_transport.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/core/realtime/ticker_subscription.dart';
import 'package:general/src/core/services/ban_service.dart';
import 'package:pusher_channels_flutter/pusher_channels_flutter.dart';

import '../../support/ticker_server_payloads.dart';

class _Port implements PusherPort {
  final log = <String>[];
  late void Function(String, String) state;
  late void Function(PusherEvent) event;
  late Future<dynamic> Function(String, String) authorize;
  late Future<dynamic> Function(String) authenticateUser;
  late void Function(String, dynamic) userEvent;
  late void Function(String, String, dynamic) memberAdded;
  late void Function(String, String, dynamic) memberRemoved;
  String? socket = '123.456';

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
    authenticateUser = onUserAuthentication;
    userEvent = onUserEvent;
    memberAdded = onMemberAdded;
    memberRemoved = onMemberRemoved;
    log.add('init $apiKey/$cluster');
    state = onConnectionState;
    event = onEvent;
    authorize = onAuthorizer;
  }

  @override
  Future<void> connect() async => log.add('connect');

  @override
  Future<void> disconnect() async => log.add('disconnect');

  @override
  Future<void> subscribe(String channel) async => log.add('subscribe $channel');

  @override
  Future<void> unsubscribe(String channel) async => log.add('unsubscribe $channel');

  @override
  Future<void> signIn() async => log.add('signin');

  @override
  Future<void> trigger(String channel, String event, String data) async =>
      log.add('trigger $channel $event $data');

  @override
  Future<String?> socketId() async => socket;
}

PusherEvent _event(String channel, String name, String data) =>
    PusherEvent(channelName: channel, eventName: name, data: data);

DioException _refusal(int status, Object? body) => DioException(
      requestOptions: RequestOptions(path: '/broadcasting/auth'),
      response: Response(
        requestOptions: RequestOptions(path: '/broadcasting/auth'),
        statusCode: status,
        data: body,
      ),
    );

class _Fixed implements Random {
  _Fixed(this.value);
  final double value;
  @override
  double nextDouble() => value;
  @override
  bool nextBool() => false;
  @override
  int nextInt(int max) => 0;
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late _Port port;
  late PusherTransport transport;
  late Future<Map<String, dynamic>> Function(String, String) auth;
  late Future<Map<String, dynamic>> Function(String) userAuth;

  setUp(() {
    RemoteAppConfig.pusherKey = 'k';
    RemoteAppConfig.pusherCluster = 'eu';
    RemoteAppConfig.realtimeEnabled = true;
    BanService.clear();
    port = _Port();
    auth = (channel, socketId) async => {'auth': 'k:sig'};
    userAuth = (socketId) async => {'auth': 'k:usig', 'user_data': '{"id":"7"}'};
    PusherTransport.signInRetryBase = const Duration(milliseconds: 20);
    transport = PusherTransport(
      port: port,
      authorizer: (channel, socketId) => auth(channel, socketId),
      userAuthorizer: (socketId) => userAuth(socketId),
    );
  });

  tearDown(() async {
    await transport.disconnect();
    BanService.clear();
    StripQueue.clear();
    RemoteAppConfig.pusherKey = '';
    RemoteAppConfig.pusherCluster = '';
    RemoteAppConfig.realtimeEnabled = false;
  });

  test('no keys from the server: disconnect, a channel and the lifecycle never reach the native plugin (it has no Pusher object, so it answers a NullPointerException)', () async {
    RemoteAppConfig.realtimeEnabled = false;
    transport.subscribe('private-user.1').listen((_) {});
    await transport.connect();
    await transport.disconnect();
    await transport.unsubscribe('private-user.1');
    transport.didChangeAppLifecycleState(AppLifecycleState.paused);
    transport.didChangeAppLifecycleState(AppLifecycleState.resumed);
    RealtimeLinks.provide(transport);
    await RealtimeLinks.stop();
    RealtimeLinks.clear();
    expect(port.log, isEmpty);
  });

  test('after a real connection the disconnect does reach the plugin', () async {
    await transport.connect();
    await transport.disconnect();
    expect(port.log, containsAllInOrder(['init k/eu', 'connect', 'disconnect']));
  });

  test('no keys from the server: no connection is opened', () async {
    RemoteAppConfig.realtimeEnabled = false;
    await transport.connect();
    expect(port.log, isEmpty);
  });

  test('a channel asked for before the connection is taken once it is up', () async {
    final events = <RealtimeEvent>[];
    transport.subscribe('ticker').listen(events.add);
    await transport.connect();
    await Future<void>.delayed(Duration.zero);
    expect(port.log, ['init k/eu', 'connect', 'subscribe ticker']);

    port.event(_event('ticker', 'Ticker', '{"kind":"text"}'));
    port.event(_event('ticker', 'pusher:subscription_succeeded', '{}'));
    await Future<void>.delayed(Duration.zero);
    expect(events.map((e) => e.event), ['Ticker', 'pusher:subscription_succeeded'],
        reason: 'joining a channel is told to its followers (a presence one with its members)');
    expect(events.first.payload, {'kind': 'text'});
    expect(events.last.payload, {'members': <Object>[]});
  });

  test('an event reaches only the channel it came on, and the all-events stream', () async {
    await transport.connect();
    final a = <RealtimeEvent>[];
    final b = <RealtimeEvent>[];
    final all = <RealtimeEvent>[];
    transport.subscribe('a').listen(a.add);
    transport.subscribe('b').listen(b.add);
    transport.events.listen(all.add);
    port.event(_event('a', 'X', '[1]'));
    await Future<void>.delayed(Duration.zero);
    expect(a.single.payload, [1]);
    expect(b, isEmpty);
    expect(all.single.channel, 'a');
  });

  test('the ban event on the private user channel reaches the ban service', () async {
    final seen = <String>[];
    BanService.presentBanned = (n) => seen.add('banned');
    BanService.leaveActiveSession = () async => seen.add('leave');
    await transport.connect();
    BanSubscription.attach(transport, 7);
    await Future<void>.delayed(Duration.zero);
    expect(port.log, contains('subscribe private-user.7'));
    port.event(_event(
      'private-user.7',
      BanService.eventName,
      '{"type":"account_banned","seq":5,"ban":{"scope":"account","reason":"x","permanent":true}}',
    ));
    await Future<void>.delayed(Duration.zero);
    expect(seen, ['banned', 'leave']);
    BanSubscription.detach();
  });

  test('a ticker event with a kind is queued for the strip; one with neither a kind nor an event is dropped', () async {
    stripRenderers.register(StripRenderer(id: 'text', builder: (_, __, ___) => const SizedBox()));
    addTearDown(stripRenderers.clear);
    await transport.connect();
    TickerSubscription.attach(transport);
    await Future<void>.delayed(Duration.zero);
    port.event(_event('ticker', TickerSubscription.eventName, '{"kind":"text","id":"1","priority":2}'));
    port.event(_event('ticker', TickerSubscription.eventName, '{"text":"no kind"}'));
    await Future<void>.delayed(Duration.zero);
    expect(StripQueue.current.value?.id, '1');
    expect(StripQueue.current.value?.kind, 'text');
    expect(StripQueue.waiting, 0);
    TickerSubscription.detach();
  });

  group('the banners the server sends on the ticker (no kind: the event they carry names the handler)', () {
    late Map<String, List<dynamic>> handled;

    setUp(() {
      handled = {};
      for (final name in ['gift_banner', 'win.lucky.gift.event', 'game.win.event', 'room.comment.event']) {
        realtimeEventHandlers.register(RealtimeEventHandler(
          id: name,
          handle: (p) => (handled[name] ??= []).add(p),
          sessionIdOf: (p) {
            if (p is! Map) return null;
            final c = p['messageContent'];
            if (c is Map) return c['place_id'] ?? (c['room'] is Map ? c['room']['id'] : null);
            return p['gift'] is Map ? p['gift']['place_id'] : null;
          },
        ));
      }
    });

    tearDown(() {
      TickerSubscription.detach();
      realtimeEventHandlers.clear();
      ActiveSessions.clear();
    });

    Future<void> send(String json) async {
      port.event(_event('ticker', TickerSubscription.eventName, json));
      await Future<void>.delayed(Duration.zero);
    }

    test('each reaches the handler of its event, whole, and nothing goes into the strip line', () async {
      await transport.connect();
      TickerSubscription.attach(transport);
      await Future<void>.delayed(Duration.zero);
      expect(port.log, contains('subscribe ticker'), reason: 'handlers alone are enough to take the channel');

      await send(TickerServerPayloads.giftOutside);
      await send(TickerServerPayloads.luckyOutside);
      await send(TickerServerPayloads.gameOutside);
      await send(TickerServerPayloads.specialOutside);

      expect(handled['gift_banner'], [jsonDecode(TickerServerPayloads.giftOutside)]);
      expect(handled['win.lucky.gift.event'], [jsonDecode(TickerServerPayloads.luckyOutside)]);
      expect(handled['game.win.event'], [jsonDecode(TickerServerPayloads.gameOutside)]);
      expect(handled['room.comment.event'], [jsonDecode(TickerServerPayloads.specialOutside)]);
      expect(StripQueue.current.value, isNull);
    });

    test('inside a session the copy about that session is dropped (the in-session copy shows it), another one is not', () async {
      var place = '12';
      ActiveSessions.register(ActiveSession(
        id: 'probe',
        isActive: () => true,
        leave: (_, __) async {},
        currentId: () => place,
      ));
      await transport.connect();
      TickerSubscription.attach(transport);
      await Future<void>.delayed(Duration.zero);

      await send(TickerServerPayloads.giftOutside);
      await send(TickerServerPayloads.luckyOutside);
      await send(TickerServerPayloads.specialOutside);
      await send(TickerServerPayloads.gameOutside);
      expect(handled.keys, ['game.win.event'], reason: 'the three are about place 12; the game names none');

      place = '13';
      await send(TickerServerPayloads.giftOutside);
      expect(handled['gift_banner'], hasLength(1));
    });

    test('an event nobody handles, and an event on another name than Ticker, reach nobody', () async {
      await transport.connect();
      TickerSubscription.attach(transport);
      await Future<void>.delayed(Duration.zero);

      await send('{"event":"nobody"}');
      await send('{"messageContent":{"event":""}}');
      port.event(_event('ticker', 'gift_banner', TickerServerPayloads.giftOutside));
      await Future<void>.delayed(Duration.zero);
      expect(handled, isEmpty);

      await send('{"kind":"k","id":"k1","event":"gift_banner"}');
      expect(handled, isEmpty, reason: 'a message with a kind goes to the strip line, not to a handler');
      expect(StripQueue.current.value?.id, 'k1');
    });

    test('the event is read at the top first, then in messageContent', () async {
      await transport.connect();
      TickerSubscription.attach(transport);
      await Future<void>.delayed(Duration.zero);

      await send('{"event":"gift_banner","messageContent":{"event":"game.win.event"}}');
      expect(handled.keys, ['gift_banner']);
      await send('{"event":"","messageContent":{"event":"game.win.event"}}');
      expect(handled.keys, ['gift_banner', 'game.win.event']);
    });
  });

  test('a 403 on a channel authorization is not asked again; user_banned stops the connection', () async {
    await transport.connect();
    var calls = 0;
    auth = (channel, socketId) async {
      calls++;
      throw _refusal(403, {'message': 'no'});
    };
    await expectLater(port.authorize('private-user.9', 's'), throwsA(isA<DioException>()));
    await expectLater(port.authorize('private-user.9', 's'), throwsA(isA<StateError>()));
    expect(calls, 1);

    auth = (channel, socketId) async => throw _refusal(403, {
          'code': 'user_banned',
          'ban': {'scope': 'account', 'permanent': true},
        });
    await expectLater(port.authorize('private-user.1', 's'), throwsA(isA<DioException>()));
    expect(BanService.realtimeStopped, isTrue);
    await Future<void>.delayed(Duration.zero);
    expect(port.log, contains('disconnect'));
  });

  test('a refused channel is asked again once the app dropped it on purpose (a lifted block)', () async {
    await transport.connect();
    var calls = 0;
    auth = (channel, socketId) async {
      calls++;
      throw _refusal(403, {'message': 'blocked'});
    };
    transport.subscribe('private-encrypted-chat.dm.1_2');
    await expectLater(port.authorize('private-encrypted-chat.dm.1_2', 's'), throwsA(isA<DioException>()));
    await expectLater(port.authorize('private-encrypted-chat.dm.1_2', 's'), throwsA(isA<StateError>()));
    expect(calls, 1);

    await transport.unsubscribe('private-encrypted-chat.dm.1_2');
    auth = (channel, socketId) async {
      calls++;
      return {'auth': 'ok'};
    };

    await port.authorize('private-encrypted-chat.dm.1_2', 's');
    expect(calls, 2);
  });

  test('a connection the server closed on purpose (terminate) comes back, each time it is closed after being up', () async {
    PusherTransport.reconnectBase = const Duration(milliseconds: 20);
    addTearDown(() => PusherTransport.reconnectBase = const Duration(seconds: 30));
    await transport.connect();
    for (var round = 1; round <= 2; round++) {
      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      port.log.clear();
      port.state('DISCONNECTED', 'CONNECTED');
      await Future<void>.delayed(const Duration(milliseconds: 60));
      expect(port.log.where((l) => l == 'connect').length, 1, reason: 'round $round: opened again without waiting for the user');
    }
  });

  test('when Pusher closes the connection (over its limit, 4004) the app asks again by itself, and stops asking once it is up', () async {
    PusherTransport.reconnectBase = const Duration(milliseconds: 20);
    addTearDown(() => PusherTransport.reconnectBase = const Duration(seconds: 30));
    await transport.connect();
    port.state('CONNECTED', 'CONNECTING');
    await Future<void>.delayed(Duration.zero);
    expect(port.log.where((l) => l == 'connect').length, 1);

    port.state('DISCONNECTED', 'CONNECTED');
    await Future<void>.delayed(const Duration(milliseconds: 60));
    expect(port.log.where((l) => l == 'connect').length, 2, reason: 'the first retry');

    port.state('DISCONNECTED', 'CONNECTING');
    await Future<void>.delayed(const Duration(milliseconds: 100));
    expect(port.log.where((l) => l == 'connect').length, 3, reason: 'and it waits longer each time, but keeps asking');

    port.state('CONNECTED', 'CONNECTING');
    await Future<void>.delayed(const Duration(milliseconds: 200));
    expect(port.log.where((l) => l == 'connect').length, 3, reason: 'connected again: no more asking');
  });

  test('after the attempt limit the app stops asking; resume asks again from the start', () async {
    PusherTransport.reconnectBase = const Duration(milliseconds: 10);
    PusherTransport.maxReconnects = 2;
    addTearDown(() {
      PusherTransport.reconnectBase = const Duration(seconds: 30);
      PusherTransport.maxReconnects = 30;
    });
    await transport.connect();
    for (var i = 0; i < 4; i++) {
      port.state('DISCONNECTED', 'CONNECTING');
      await Future<void>.delayed(const Duration(milliseconds: 60));
    }
    expect(port.log.where((l) => l == 'connect').length, 3, reason: 'the first connect plus two retries, then it stops');

    transport.didChangeAppLifecycleState(AppLifecycleState.resumed);
    await Future<void>.delayed(Duration.zero);
    expect(port.log.where((l) => l == 'connect').length, 4, reason: 'resume asks again');

    for (var i = 0; i < 4; i++) {
      port.state('DISCONNECTED', 'CONNECTING');
      await Future<void>.delayed(const Duration(milliseconds: 60));
    }
    expect(port.log.where((l) => l == 'connect').length, 6, reason: 'the count started over: two more retries');

    await transport.connect();
    await Future<void>.delayed(Duration.zero);
    expect(port.log.where((l) => l == 'connect').length, 7, reason: 'a new connect() asks again too');
  });

  test('the wait before a retry is spread over the upper half of the doubling delay, capped at five minutes', () {
    addTearDown(() => PusherTransport.jitterSource = Random());
    PusherTransport.jitterSource = _Fixed(0);
    expect(PusherTransport.reconnectDelay(0), const Duration(seconds: 15));
    expect(PusherTransport.reconnectDelay(2), const Duration(seconds: 60));
    expect(PusherTransport.reconnectDelay(20), const Duration(seconds: 150));
    PusherTransport.jitterSource = _Fixed(0.999999);
    expect(PusherTransport.reconnectDelay(0).inMilliseconds, inInclusiveRange(29000, 30000));
    expect(PusherTransport.reconnectDelay(20).inMilliseconds, inInclusiveRange(299000, 300000));
    PusherTransport.jitterSource = Random(7);
    for (var attempt = 0; attempt < 40; attempt++) {
      final full = const Duration(seconds: 30) * (1 << (attempt > 10 ? 10 : attempt));
      final top = full > const Duration(minutes: 5) ? const Duration(minutes: 5) : full;
      final d = PusherTransport.reconnectDelay(attempt);
      expect(d, greaterThanOrEqualTo(top * 0.5));
      expect(d, lessThanOrEqualTo(top));
    }
  });

  test('a connection released by the app going to the background is not reopened by the retry', () async {
    PusherTransport.reconnectBase = const Duration(milliseconds: 20);
    addTearDown(() => PusherTransport.reconnectBase = const Duration(seconds: 30));
    await transport.connect();
    transport.didChangeAppLifecycleState(AppLifecycleState.paused);
    port.state('DISCONNECTED', 'CONNECTED');
    await Future<void>.delayed(const Duration(milliseconds: 80));
    expect(port.log.where((l) => l == 'connect').length, 1);
  });

  test('a retry already waiting when the app goes to the background does not reopen the connection', () async {
    PusherTransport.reconnectBase = const Duration(milliseconds: 20);
    addTearDown(() => PusherTransport.reconnectBase = const Duration(seconds: 30));
    await transport.connect();
    port.state('DISCONNECTED', 'CONNECTED');
    transport.didChangeAppLifecycleState(AppLifecycleState.paused);
    await Future<void>.delayed(const Duration(milliseconds: 80));
    expect(port.log.where((l) => l == 'connect').length, 1);
  });

  test('a drop while released by the background leaves no retry behind for after the resume', () async {
    PusherTransport.reconnectBase = const Duration(milliseconds: 40);
    addTearDown(() => PusherTransport.reconnectBase = const Duration(seconds: 30));
    await transport.connect();
    transport.didChangeAppLifecycleState(AppLifecycleState.paused);
    port.state('DISCONNECTED', 'CONNECTED');
    transport.didChangeAppLifecycleState(AppLifecycleState.resumed);
    await Future<void>.delayed(const Duration(milliseconds: 120));
    expect(port.log.where((l) => l == 'connect').length, 2, reason: 'only the resume asks');
  });

  test('a connection that falls after a known ban stays down', () async {
    BanService.presentBanned = (_) {};
    await BanService.onEvent({
      'type': 'account_banned',
      'ban': {'scope': 'account', 'reason': 'x', 'permanent': true},
    });
    await transport.connect();
    port.state('DISCONNECTED', 'CONNECTED');
    await Future<void>.delayed(Duration.zero);
    expect(BanService.realtimeStopped, isTrue);
    expect(port.log.last, 'disconnect');
  });

  test('the strip queue orders by priority and drops a repeated id', () {
    StripQueue.push(const StripItem(id: 'a', kind: 'k'));
    StripQueue.push(const StripItem(id: 'b', kind: 'k'));
    StripQueue.push(const StripItem(id: 'c', kind: 'k', priority: 9));
    StripQueue.push(const StripItem(id: 'b', kind: 'k'));
    expect(StripQueue.current.value?.id, 'a');
    expect(StripQueue.waiting, 2);
    StripQueue.dismissCurrent();
    expect(StripQueue.current.value?.id, 'c');
    StripQueue.dismissCurrent();
    expect(StripQueue.current.value?.id, 'b');
  });

  group('official Pusher features', () {
    test('signing in happens by itself once the connection is up, and every connection is announced after it', () async {
      var announced = 0;
      transport.onConnectionEstablished.listen((_) => announced++);
      await transport.connect();
      expect(port.log, isNot(contains('signin')));

      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      expect(port.log.where((l) => l == 'signin'), hasLength(1));
      expect(announced, 1);

      port.state('DISCONNECTED', 'CONNECTED');
      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      expect(announced, 2, reason: 'a reconnect is announced so followers can sync');
      expect(port.log.where((l) => l == 'signin'), hasLength(1), reason: 'the library signs in again by itself');
    });

    test('going to the background and coming back signs in again on the new connection, once', () async {
      await transport.connect();
      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      expect(port.log.where((l) => l == 'signin'), hasLength(1));

      final binding = TestWidgetsFlutterBinding.instance;
      binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
      port.state('DISCONNECTED', 'CONNECTED');
      binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await Future<void>.delayed(Duration.zero);
      expect(port.log.where((l) => l == 'connect'), hasLength(2), reason: 'coming back reopens the connection');

      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      expect(port.log.where((l) => l == 'signin'), hasLength(2), reason: 'the new connection signs in again');

      port.state('CONNECTED', 'CONNECTED');
      await Future<void>.delayed(Duration.zero);
      expect(port.log.where((l) => l == 'signin'), hasLength(2), reason: 'a repeated CONNECTED does not sign in twice');
    });

    test('the user authentication goes to the server with the socket id', () async {
      String? asked;
      final t = PusherTransport(
        port: port,
        authorizer: (c, s) async => {'auth': 'k:sig'},
        userAuthorizer: (socketId) async {
          asked = socketId;
          return {'auth': 'k:usig', 'user_data': '{"id":"7"}'};
        },
      );
      await t.connect();
      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      final answer = await port.authenticateUser('123.456');
      expect(asked, '123.456');
      expect(answer, {'auth': 'k:usig', 'user_data': '{"id":"7"}'});
      await t.disconnect();
    });

    test('a refused user authentication never reaches the native side as a fault: no signin, a retry later, and the native question is always answered whole', () async {
      var calls = 0;
      userAuth = (socketId) async {
        calls++;
        if (calls == 1) throw _refusal(429, {'message': 'Too Many Attempts.'});
        if (calls == 2) throw _refusal(500, null);
        if (calls == 3) return {'auth': 'k:usig'};
        return {'auth': 'k:usig', 'user_data': '{"id":"7"}'};
      };
      await transport.connect();
      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      expect(port.log.where((l) => l == 'signin'), isEmpty, reason: 'the 429 is caught here: the native side is not asked to sign in on it');

      final answer = await port.authenticateUser('123.456');
      expect(answer, isA<Map>());
      expect((answer as Map).keys, containsAll(['auth', 'user_data']), reason: 'a native question never gets an answer without both fields: the library ends the app on it');

      await Future<void>.delayed(const Duration(milliseconds: 400));
      expect(calls, greaterThanOrEqualTo(4), reason: 'it asks again after a wait, a 500 and a half answer included');
      expect(port.log.where((l) => l == 'signin'), hasLength(1), reason: 'and signs in once an answer it can use is in hand');
      expect(await port.authenticateUser('123.456'), {'auth': 'k:usig', 'user_data': '{"id":"7"}'});
    });

    test('a native question with no answer in hand (the library asking by itself after a reconnect) gets a whole unusable answer and a new signin', () async {
      userAuth = (socketId) async => {'auth': 'k:usig', 'user_data': '{"id":"7"}'};
      await transport.connect();
      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      expect(port.log.where((l) => l == 'signin'), hasLength(1));
      expect(await port.authenticateUser('1.2'), {'auth': 'k:usig', 'user_data': '{"id":"7"}'});

      final answer = await port.authenticateUser('1.2') as Map;
      expect(answer.keys, containsAll(['auth', 'user_data']));
      await Future<void>.delayed(const Duration(milliseconds: 50));
      expect(port.log.where((l) => l == 'signin'), hasLength(2), reason: 'the signin that would have been lost is made again');
    });

    test('a banned user is neither signed in nor handed a ready answer', () async {
      var asked = 0;
      userAuth = (socketId) async {
        asked++;
        return {'auth': 'k:usig', 'user_data': '{"id":"7"}'};
      };
      await transport.connect();
      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      BanService.realtimeStopped = true;
      final before = asked;
      await transport.signIn();
      expect(asked, before, reason: 'no authorization is asked for once realtime is stopped');
      await transport.signIn();
      final answer = await port.authenticateUser('1.2') as Map;
      expect(answer['auth'], isNot('k:usig'));
    });

    test('the watchlist reports each user id coming online or going offline', () async {
      await transport.connect();
      final changes = <WatchlistChange>[];
      final events = <RealtimeEvent>[];
      transport.watchlist.listen(changes.add);
      transport.events.listen(events.add);
      port.userEvent(
        'pusher_internal:watchlist_events',
        '{"events":[{"name":"online","user_ids":["1","2"]},{"name":"offline","user_ids":["3"]}]}',
      );
      port.userEvent('pusher_internal:something_else', '{}');
      await Future<void>.delayed(Duration.zero);
      expect(changes, const [
        WatchlistChange(userId: '1', online: true),
        WatchlistChange(userId: '2', online: true),
        WatchlistChange(userId: '3', online: false),
      ]);
      expect(events.map((e) => '${e.channel}/${e.event}/${e.payload['user_id']}'),
          ['watchlist/online/1', 'watchlist/online/2', 'watchlist/offline/3']);
    });

    test('a presence channel hands its members on joining and when one comes or goes', () async {
      await transport.connect();
      final events = <RealtimeEvent>[];
      transport.subscribe('presence-room.1').listen(events.add);
      await Future<void>.delayed(Duration.zero);
      expect(port.log, contains('subscribe presence-room.1'));

      port.event(_event(
        'presence-room.1',
        'pusher:subscription_succeeded',
        '{"presence":{"count":2,"ids":["1","2"],"hash":{"1":{"name":"a"},"2":{"name":"b"}}}}',
      ));
      port.memberAdded('presence-room.1', '3', {'name': 'c'});
      port.memberRemoved('presence-room.1', '1', {'name': 'a'});
      await Future<void>.delayed(Duration.zero);
      expect(events.map((e) => e.event), ['pusher:subscription_succeeded', 'pusher:member_added', 'pusher:member_removed']);
      expect(events[0].payload, {
        'members': [
          {'id': '1', 'info': {'name': 'a'}},
          {'id': '2', 'info': {'name': 'b'}},
        ],
      });
      expect(events[1].payload, {'id': '3', 'info': {'name': 'c'}});
      expect(events[2].payload, {'id': '1'});
    });

    test('an encrypted channel is subscribed by name and its (already decrypted) events arrive like any other', () async {
      await transport.connect();
      final events = <RealtimeEvent>[];
      transport.subscribe('private-encrypted-wallet.7').listen(events.add);
      await Future<void>.delayed(Duration.zero);
      expect(port.log, contains('subscribe private-encrypted-wallet.7'));
      port.event(_event('private-encrypted-wallet.7', 'BalanceChanged', '{"coins":5}'));
      await Future<void>.delayed(Duration.zero);
      expect(events.single.payload, {'coins': 5});
    });

    test('a client event goes out on a private or presence channel, as JSON', () async {
      await transport.connect();
      port.state('CONNECTED', 'CONNECTING');
      await transport.trigger('private-chat.5', 'client-typing', {'on': true});
      await transport.trigger('presence-room.1', 'client-hi', {});
      expect(port.log, containsAll(['trigger private-chat.5 client-typing {"on":true}', 'trigger presence-room.1 client-hi {}']));
    });

    test('a client event is refused when it cannot be one: no client- prefix, a public or an encrypted channel, no connection', () async {
      await transport.connect();
      port.state('CONNECTED', 'CONNECTING');
      expect(() => transport.trigger('private-chat.5', 'typing', {}), throwsArgumentError);
      expect(() => transport.trigger('ticker', 'client-x', {}), throwsArgumentError);
      expect(() => transport.trigger('private-encrypted-x', 'client-x', {}), throwsArgumentError);
      port.state('DISCONNECTED', 'CONNECTED');
      expect(() => transport.trigger('private-chat.5', 'client-x', {}), throwsStateError);
      expect(port.log.where((l) => l.startsWith('trigger')), isEmpty);
    });

    test('the socket id is the connection\'s, and null before there is one', () async {
      expect(await transport.socketId, isNull);
      await transport.connect();
      expect(await transport.socketId, '123.456');
      port.socket = null;
      expect(await transport.socketId, isNull);
    });
  });

  group('the panel changes the Key or the Cluster', () {
    test('an open connection moves to the new Key: the native side gets it, the channels are joined again on their old streams, and the user signs in again', () async {
      final seen = <RealtimeEvent>[];
      transport.subscribe('private-user.1').listen(seen.add);
      await transport.connect();
      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      expect(port.log.where((l) => l == 'signin'), hasLength(1));
      port.log.clear();

      RemoteAppConfig.pusherKey = 'k2';
      await transport.connect();
      expect(port.log, ['init k2/eu', 'connect', 'subscribe private-user.1']);

      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      expect(port.log.where((l) => l == 'signin'), hasLength(1), reason: 'a new connection signs in again');
      port.event(_event('private-user.1', 'Seen', '{"n":1}'));
      await Future<void>.delayed(Duration.zero);
      expect(seen.map((e) => e.event), ['Seen'], reason: 'the follower kept its stream');
    });

    test('a new Cluster alone moves it too', () async {
      await transport.connect();
      port.log.clear();
      RemoteAppConfig.pusherCluster = 'mt1';
      await transport.connect();
      expect(port.log, ['init k/mt1', 'connect']);
    });

    test('the same keys again change nothing: no new init, no new connection', () async {
      await transport.connect();
      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      port.log.clear();
      await transport.connect();
      expect(port.log, isEmpty);
    });

    test('a new Key while the app is in the background waits for the return, then opens with it', () async {
      await transport.connect();
      port.state('CONNECTED', 'CONNECTING');
      await Future<void>.delayed(Duration.zero);
      transport.didChangeAppLifecycleState(AppLifecycleState.paused);
      port.log.clear();

      RemoteAppConfig.pusherKey = 'k2';
      await transport.connect();
      expect(port.log, isEmpty, reason: 'nothing is opened in the background');

      transport.didChangeAppLifecycleState(AppLifecycleState.resumed);
      await Future<void>.delayed(Duration.zero);
      expect(port.log, ['init k2/eu', 'connect']);
    });
  });
}

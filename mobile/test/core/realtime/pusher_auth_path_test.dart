import 'dart:async';
import 'dart:convert';

import 'package:dio_cache_interceptor/dio_cache_interceptor.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/realtime/pusher_transport.dart';
import 'package:pusher_channels_flutter/pusher_channels_flutter.dart';

/// The channel authorization went to `/broadcasting/auth` (404 on the server: the route lives under `/api`) while every
/// other test injected its own authorizer. This one runs the transport's own HTTP authorizers against the real request
/// path (the singleton DioFactory) and a server that answers only on the routes the server really has.
class _Server implements HttpClientAdapter {
  final seen = <RequestOptions>[];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    seen.add(options);
    final path = options.uri.path;
    Map<String, dynamic>? answer;
    if (path == '/api/broadcasting/auth') {
      final channel = (options.data as Map)['channel_name'] as String;
      answer = {'auth': 'k:sig'};
      if (channel.startsWith('private-encrypted-')) answer['shared_secret'] = 'c2VjcmV0';
      if (channel.startsWith('presence-')) answer['channel_data'] = '{"user_id":"20"}';
    } else if (path == '/api/broadcasting/user-auth') {
      answer = {'auth': 'k:sig', 'user_data': '{"id":"20"}'};
    }
    if (answer == null) {
      return ResponseBody.fromString('{"message":"not found"}', 404, headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      });
    }
    return ResponseBody.fromString(jsonEncode(answer), 200, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}

class _Port implements PusherPort {
  late Future<dynamic> Function(String, String) authorize;
  late Future<dynamic> Function(String) authenticateUser;
  late void Function(String, String) state;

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
    authorize = onAuthorizer;
    state = onConnectionState;
    authenticateUser = onUserAuthentication;
  }

  @override
  Future<void> connect() async {}
  @override
  Future<void> disconnect() async {}
  @override
  Future<void> subscribe(String channel) async {}
  @override
  Future<void> unsubscribe(String channel) async {}
  final signedIn = Completer<void>();
  @override
  Future<void> signIn() async {
    if (!signedIn.isCompleted) signedIn.complete();
  }
  bool triggerFails = false;

  @override
  Future<void> trigger(String channel, String event, String data) async {
    if (triggerFails) throw PlatformException(code: 'PusherChannelsFlutter', message: 'Channel is not subscribed');
  }
  @override
  Future<String?> socketId() async => '123.456';
}

Future<void> _token(String token) async {
  try {
    await SecureTokenStore.savePrimaryToken(token);
  } catch (_) {}
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late _Server server;
  late _Port port;
  late PusherTransport transport;
  late DioFactory http;

  setUp(() async {
    DioFactory.cacheStore = MemCacheStore();
    server = _Server();
    http = DioFactory.forTest(baseUrl: 'http://test.invalid');
    http.dio.httpClientAdapter = server;
    PusherTransport.httpClient = http;
    await _token('t');
    BanService.clear();
    RemoteAppConfig.pusherKey = 'k';
    RemoteAppConfig.pusherCluster = 'eu';
    RemoteAppConfig.realtimeEnabled = true;
    port = _Port();
    transport = PusherTransport(port: port);
    await transport.connect();
  });

  tearDown(() async {
    await transport.disconnect();
    PusherTransport.httpClient = null;
    await _token('');
    BanService.clear();
    RemoteAppConfig.pusherKey = '';
    RemoteAppConfig.pusherCluster = '';
    RemoteAppConfig.realtimeEnabled = false;
  });

  test('a private channel is authorized at /api/broadcasting/auth, the route the server has', () async {
    final answer = await port.authorize('private-user.20', '123.456') as Map;
    expect(server.seen.single.method, 'POST');
    expect(server.seen.single.uri.path, '${EndPoints.baseURL}/broadcasting/auth');
    expect(server.seen.single.uri.path, endsWith('/api/broadcasting/auth'));
    expect(answer['auth'], 'k:sig');
  });

  test('an encrypted channel gets its shared_secret back, a presence channel its channel_data, untouched', () async {
    final encrypted = await port.authorize('private-encrypted-chat.dm.20_21', '123.456') as Map;
    expect(encrypted['shared_secret'], 'c2VjcmV0');
    final presence = await port.authorize('presence-chat.dm.20_21', '123.456') as Map;
    expect(presence['channel_data'], '{"user_id":"20"}');
    expect(server.seen.last.data, {'socket_id': '123.456', 'channel_name': 'presence-chat.dm.20_21'});
    expect(server.seen.last.contentType, Headers.formUrlEncodedContentType);
  });

  test('the user authentication keeps going to /api/broadcasting/user-auth', () async {
    port.state('CONNECTED', 'CONNECTING');
    // the transport asks the server for the answer, then tells the native side to sign in: that call is the moment the answer is ready
    await port.signedIn.future.timeout(const Duration(seconds: 10));
    final answer = await port.authenticateUser('123.456') as Map;
    expect(server.seen.single.uri.path, endsWith('/api/broadcasting/user-auth'));
    expect(answer['user_data'], '{"id":"20"}');
  });

  test('a client event the native side refuses (channel not subscribed yet) is not thrown at the caller', () async {
    port.state('CONNECTED', 'CONNECTING');
    port.triggerFails = true;
    await transport.trigger('presence-chat.dm.20_21', 'client-typing', {'user_id': 20});
  });
}

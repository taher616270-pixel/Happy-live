// A refused channel authorization is reported by the rule of the HTTP layer: the 503 `realtime_unavailable` the server answers while
// the admin has not set Pusher for the client is a log line (like a 401), not a Crashlytics issue; a real fault still is one.
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/realtime/pusher_transport.dart';
import 'package:general/src/core/services/ban_service.dart';
import 'package:pusher_channels_flutter/pusher_channels_flutter.dart';

import '../../support/crashlytics_channel.dart';

class _Port implements PusherPort {
  late void Function(String, String) state;
  late Future<dynamic> Function(String, String) authorize;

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
    authorize = onAuthorizer;
  }

  @override
  Future<void> connect() async {}
  @override
  Future<void> disconnect() async {}
  @override
  Future<void> subscribe(String channel) async {}
  @override
  Future<void> unsubscribe(String channel) async {}
  @override
  Future<void> signIn() async {}
  @override
  Future<void> trigger(String channel, String event, String data) async {}
  @override
  Future<String?> socketId() async => '1.2';
}

DioException _refusal(int status, Object? body, {Map<String, dynamic>? extra}) {
  final o = RequestOptions(path: '/broadcasting/auth', baseUrl: 'http://test.invalid/api', method: 'POST', extra: extra);
  return DioException(requestOptions: o, type: DioExceptionType.badResponse, response: Response(requestOptions: o, statusCode: status, data: body));
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  const channel = 'private-user.5';
  late _Port port;
  late PusherTransport transport;
  late Object refusal;

  setUpAll(CrashlyticsChannel.install);

  setUp(() {
    CrashlyticsChannel.clear();
    RemoteAppConfig.pusherKey = 'k';
    RemoteAppConfig.pusherCluster = 'eu';
    RemoteAppConfig.realtimeEnabled = true;
    BanService.clear();
    PusherTransport.authSignInReserve = 0;
    PusherTransport.authRetryBase = const Duration(minutes: 5);
    port = _Port();
    transport = PusherTransport(port: port, authorizer: (c, s) async => throw refusal, userAuthorizer: (s) async => {'auth': 'k:u', 'user_data': '{"id":"5"}'});
  });

  tearDown(() async {
    await transport.disconnect();
    BanService.clear();
    RemoteAppConfig.pusherKey = '';
    RemoteAppConfig.pusherCluster = '';
    RemoteAppConfig.realtimeEnabled = false;
  });

  Future<void> refuse() async {
    transport.subscribe(channel);
    await transport.connect();
    port.state('CONNECTED', 'CONNECTING');
    await Future<void>.delayed(const Duration(milliseconds: 1));
    try {
      await port.authorize(channel, 's');
    } catch (_) {}
    await CrashlyticsChannel.settle();
  }

  test('503 realtime_unavailable (Pusher not set by the admin yet) is a log line, not an issue', () async {
    refusal = _refusal(503, {'error': 'realtime_unavailable'});
    await refuse();
    expect(CrashlyticsChannel.issues, isEmpty);
    expect(CrashlyticsChannel.logs, contains('[Realtime] authorize/$channel failed: dio badResponse 503: POST /api/broadcasting/auth'));
  });

  test('a 500 the HTTP layer already recorded is not recorded a second time', () async {
    refusal = _refusal(500, {'message': 'x'}, extra: {'crashlytics_recorded': true});
    await refuse();
    expect(CrashlyticsChannel.issues, isEmpty);
  });

  test('a real fault of the authorization is still an issue', () async {
    refusal = StateError('the authorizer broke');
    await refuse();
    expect(CrashlyticsChannel.issues, ['recordError']);
  });
}

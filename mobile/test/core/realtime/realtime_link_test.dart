import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/realtime/realtime_link.dart';

class _Link implements RealtimeLink {
  final log = <String>[];

  @override
  Stream<RealtimeEvent> get events => const Stream.empty();

  @override
  Stream<bool> get connection => const Stream.empty();

  @override
  Stream<void> get onConnectionEstablished => const Stream.empty();

  @override
  Stream<WatchlistChange> get watchlist => const Stream.empty();

  @override
  Future<String?> get socketId async => null;

  @override
  Future<void> signIn() async {}

  @override
  Future<void> trigger(String channel, String event, Map<String, dynamic> data) async {}

  @override
  Future<void> connect() async => log.add('connect');

  @override
  Future<void> disconnect() async => log.add('disconnect');

  @override
  Stream<RealtimeEvent> subscribe(String channel) {
    log.add('subscribe $channel');
    return const Stream.empty();
  }

  @override
  Future<void> unsubscribe(String channel) async => log.add('unsubscribe $channel');
}

void main() {
  tearDown(() {
    RealtimeLinks.clear();
    RemoteAppConfig.pusherKey = '';
    RemoteAppConfig.pusherCluster = '';
    RemoteAppConfig.realtimeEnabled = false;
  });

  test('start prepares followers, tells them it is up, and waits for the keys to connect', () async {
    final link = _Link();
    RealtimeLinks.provide(link);
    RealtimeLinks.retryEvery = const Duration(days: 1);
    final log = <String>[];
    RealtimeLinks.onPrepare(() => log.add('prepare'));
    RealtimeLinks.onStart(() => log.add('started'));
    await RealtimeLinks.start();
    await Future<void>.delayed(Duration.zero);
    expect(log, ['prepare', 'started']);
    expect(link.log, isEmpty, reason: 'no keys and no user yet: nothing is opened');
  });

  test('stop closes the connection', () async {
    final link = _Link();
    RealtimeLinks.provide(link);
    await RealtimeLinks.stop();
    expect(link.log, ['disconnect']);
  });
}

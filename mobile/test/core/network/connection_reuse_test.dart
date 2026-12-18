import 'dart:io';

import 'package:dio/io.dart';
import 'package:dio_cache_interceptor/dio_cache_interceptor.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

void main() {
  late HttpServer server;
  final ports = <int>[];

  setUp(() async {
    HttpOverrides.global = null;
    ports.clear();
    DioFactory.cacheStore = MemCacheStore();
    try {
      await SecureTokenStore.savePrimaryToken('t');
    } catch (_) {}
    server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    server.listen((request) {
      ports.add(request.connectionInfo!.remotePort);
      request.response
        ..headers.contentType = ContentType.json
        ..write('{"data":[]}');
      request.response.close();
    });
  });
  tearDown(() => server.close(force: true));

  test('five requests one after the other travel on one connection', () async {
    final factory = DioFactory.forTest(baseUrl: 'http://127.0.0.1:${server.port}/api');
    for (var i = 0; i < 5; i++) {
      await factory.get('/ping$i');
    }
    expect(ports.length, 5);
    expect(ports.toSet().length, 1, reason: 'a new connection per request is a new handshake per request');
  });

  test('both Dio clients hold a connection for a minute, not the 15 s dart:io keeps it', () {
    final api = DioFactory.forTest(baseUrl: 'http://127.0.0.1:1/api').dio.httpClientAdapter;
    final download = DioFactory.createDownloadDio().httpClientAdapter;
    for (final adapter in [api, download]) {
      expect(adapter, isA<IOHttpClientAdapter>());
      final client = (adapter as IOHttpClientAdapter).createHttpClient!();
      expect(client.idleTimeout, const Duration(seconds: 60));
      client.close(force: true);
    }
  });
}

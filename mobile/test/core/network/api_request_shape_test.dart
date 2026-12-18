import 'dart:convert';

import 'package:dio_cache_interceptor/dio_cache_interceptor.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

class _Recorder implements HttpClientAdapter {
  final seen = <RequestOptions>[];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    seen.add(options);
    return ResponseBody.fromString(jsonEncode({'ok': true}), 200, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}

Future<void> _token(String token) async {
  try {
    await SecureTokenStore.savePrimaryToken(token);
  } catch (_) {}
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late _Recorder adapter;
  late DioFactory factory;

  setUp(() async {
    DioFactory.cacheStore = MemCacheStore();
    adapter = _Recorder();
    factory = DioFactory.forTest();
    factory.dio.httpClientAdapter = adapter;
    await _token('t');
  });
  tearDown(() => _token(''));

  test('a POST that passes only a content type still goes out as POST (the realtime channel auth)', () async {
    await factory.post(
      'https://example.test/broadcasting/auth',
      data: {'socket_id': '1.2', 'channel_name': 'private-x'},
      options: Options(contentType: Headers.formUrlEncodedContentType),
    );
    expect(adapter.seen.single.method, 'POST');
    expect(adapter.seen.single.contentType, Headers.formUrlEncodedContentType);
  });

  test('every verb keeps its own method when options are passed', () async {
    final o = Options(contentType: Headers.formUrlEncodedContentType);
    await factory.put('https://example.test/a', options: o);
    await factory.patch('https://example.test/a', options: o);
    await factory.delete('https://example.test/a', options: o);
    await factory.get('https://example.test/a', options: o);
    expect(adapter.seen.map((r) => r.method), ['PUT', 'PATCH', 'DELETE', 'GET']);
  });

  group('signed out', () {
    setUp(() => _token(''));

    test('a call that needs a session fails with a readable error instead of an empty 401 answer', () async {
      Object? caught;
      try {
        await factory.get('/community/notifications');
      } catch (e) {
        caught = e;
      }
      expect(caught, isA<DioException>());
      expect(adapter.seen, isEmpty, reason: 'nothing leaves the phone without a session');
      final failure = NetworkExceptions.getDioException(caught);
      expect(failure, isA<UnauthorizedRequest>());
      expect(NetworkExceptions.getErrorMessage(failure), StringManager.sessionExpired.tr());
    });

    test('a public path still goes out', () async {
      await factory.get(EndPoints.i18nLanguages);
      expect(adapter.seen, hasLength(1));
    });
  });

  group('an error answer that is not JSON', () {
    for (final status in [400, 401, 403, 404, 409, 413, 422, 429, 500, 502, 503]) {
      test('$status with an HTML body still carries words', () {
        final failure = NetworkExceptions.handleResponse(Response<dynamic>(
          requestOptions: RequestOptions(path: '/x'),
          statusCode: status,
          data: '<html><body>Bad gateway</body></html>',
        ));
        expect(NetworkExceptions.getErrorMessage(failure), isNotEmpty);
      });
    }

    test('a JSON answer keeps the server wording', () {
      final failure = NetworkExceptions.handleResponse(Response<dynamic>(
        requestOptions: RequestOptions(path: '/x'),
        statusCode: 400,
        data: {'message': 'Nope'},
      ));
      expect(NetworkExceptions.getErrorMessage(failure), 'Nope');
    });
  });
}

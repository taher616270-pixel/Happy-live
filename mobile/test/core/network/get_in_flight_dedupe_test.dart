import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:dio_cache_interceptor/dio_cache_interceptor.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// Holds every request until [release], so several callers are on the wire together.
class _Gate implements HttpClientAdapter {
  final seen = <String>[];
  final _open = Completer<void>();
  bool fail = false;

  void release() => _open.complete();

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    seen.add('${options.method} ${options.uri.path}?${options.uri.query}');
    await _open.future;
    if (fail) return ResponseBody.fromString('{}', 422);
    return ResponseBody.fromString(jsonEncode({'data': seen.length}), 200, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(() async {
    final tmp = await Directory.systemTemp.createTemp('dedupe_lang');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'en');
    DioFactory.cacheStore = MemCacheStore();
    try {
      await SecureTokenStore.savePrimaryToken('t');
    } catch (_) {}
  });

  DioFactory build(_Gate gate) {
    final factory = DioFactory.forTest();
    factory.dio.httpClientAdapter = gate;
    return factory;
  }

  test('three my-data GETs at once are one request on the network', () async {
    final gate = _Gate();
    final f = build(gate);
    final calls = [f.get('/my-data'), f.get('/my-data'), f.get('/my-data')];
    await Future<void>.delayed(const Duration(milliseconds: 20));
    gate.release();
    final answers = await Future.wait(calls);
    expect(gate.seen.length, 1);
    expect(answers.map((r) => r.data['data']).toSet().length, 1);
  });

  test('another query, another user, a progress callback or a cancel token is its own request', () async {
    final gate = _Gate();
    final f = build(gate);
    final calls = [
      f.get('/my-data'),
      f.get('/my-data', queryParameters: {'a': 1}),
      f.get('/my-data', cancelToken: CancelToken()),
      f.get('/my-data', onSendProgress: (_, __) {}),
    ];
    await Future<void>.delayed(const Duration(milliseconds: 20));
    gate.release();
    await Future.wait(calls);
    expect(gate.seen.length, 4);
  });

  test('once answered the next GET is a fresh request, and a failure is not kept', () async {
    final gate = _Gate()..fail = true;
    final f = build(gate);
    gate.release();
    await expectLater(f.get('/my-data'), throwsA(isA<DioException>()));
    await expectLater(f.get('/my-data'), throwsA(isA<DioException>()));
    expect(gate.seen.length, 2);
  });

  /// Fires [first], changes the world with [change], fires [second]; both are on the wire together.
  Future<int> requestsFor(
    Future<void> Function(DioFactory f) first,
    Future<void> Function() change,
    Future<void> Function(DioFactory f) second,
  ) async {
    final gate = _Gate();
    final f = build(gate);
    final a = first(f);
    await Future<void>.delayed(const Duration(milliseconds: 10));
    await change();
    final b = second(f);
    await Future<void>.delayed(const Duration(milliseconds: 10));
    gate.release();
    await Future.wait([a, b]);
    return gate.seen.length;
  }

  Future<void> same() async {}

  test('the same GET asked again is one request (control for the cases below)', () async {
    expect(await requestsFor((f) => f.get('/x'), same, (f) => f.get('/x')), 1);
  });

  test('a user who signs in while the GET of another user is still out gets a request of his own', () async {
    final n = await requestsFor((f) => f.get('/my-data'), () async {
        try {
          await SecureTokenStore.savePrimaryToken('B');
        } catch (_) {} // no secure storage in a unit run; the in-memory token is already B
      }, (f) => f.get('/my-data'));
    expect(n, 2);
  });

  test('a language change while a GET is out makes the next one its own request', () async {
    final n = await requestsFor(
      (f) => f.get('/countries'),
      () => Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'ar'),
      (f) => f.get('/countries'),
    );
    expect(n, 2);
  });

  test('another header, another option header or another response type is its own request', () async {
    expect(await requestsFor((f) => f.get('/x', headers: {'h': '1'}), same, (f) => f.get('/x', headers: {'h': '2'})), 2);
    expect(await requestsFor((f) => f.get('/x', options: Options(headers: {'h': '1'})), same, (f) => f.get('/x', options: Options(headers: {'h': '2'}))), 2);
    expect(await requestsFor((f) => f.get('/x', options: Options(responseType: ResponseType.json)), same, (f) => f.get('/x', options: Options(responseType: ResponseType.plain))), 2);
  });

  test('a forced refresh is its own request, and a header order does not matter', () async {
    expect(await requestsFor((f) => f.get('/x'), same, (f) => f.get('/x', forceRefresh: true)), 2);
    expect(await requestsFor((f) => f.get('/x', headers: {'a': '1', 'b': '2'}), same, (f) => f.get('/x', headers: {'b': '2', 'a': '1'})), 1);
  });

  test('a call that carries a scope token is never shared', () async {
    Future<void> scoped(DioFactory f) => f.get('/x', options: Options(extra: {DioFactory.scopeCancelKey: CancelToken()}));
    expect(await requestsFor(scoped, same, scoped), 2);
  });

  test('values that hold the separators of a key cannot run into each other', () async {
    final n = await requestsFor(
      (f) => f.get('/x', queryParameters: {'a': 'x&b=y'}),
      same,
      (f) => f.get('/x', queryParameters: {'a': 'x', 'b': 'y'}),
    );
    expect(n, 2);
    final k = await requestsFor(
      (f) => f.get('/x', queryParameters: {'a': 'x, b: y'}),
      same,
      (f) => f.get('/x', queryParameters: {'a': 'x', 'b': 'y'}),
    );
    expect(k, 2, reason: 'one value that spells another map out is not that map');
    final m = await requestsFor((f) => f.get('/x|', queryParameters: {'a': 'b'}), same, (f) => f.get('/x', queryParameters: {'|a': 'b'}));
    expect(m, 2);
  });
}

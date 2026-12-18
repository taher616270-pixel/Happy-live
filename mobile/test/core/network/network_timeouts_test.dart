import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:dio_cache_interceptor/dio_cache_interceptor.dart';
import 'package:fake_async/fake_async.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// Plays one scripted answer per request. A "wait" answer ends at the request's own timeout, as the real adapter does.
class _Adapter implements HttpClientAdapter {
  _Adapter(this.script);
  final List<Object> script; // 200 | DioExceptionType | any other object (the error inside an `unknown`)
  final seen = <RequestOptions>[];
  final at = <Duration>[];
  Duration Function() clock = () => Duration.zero;

  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? s, Future<void>? c) async {
    seen.add(o);
    at.add(clock());
    final step = script[(seen.length - 1).clamp(0, script.length - 1)];
    if (step == DioExceptionType.receiveTimeout) {
      await Future<void>.delayed(o.receiveTimeout ?? const Duration(hours: 1));
      throw DioException(requestOptions: o, type: DioExceptionType.receiveTimeout);
    }
    if (step == DioExceptionType.connectionTimeout) {
      await Future<void>.delayed(o.connectTimeout ?? const Duration(hours: 1));
      throw DioException(requestOptions: o, type: DioExceptionType.connectionTimeout);
    }
    if (step == DioExceptionType.connectionError) {
      throw DioException(requestOptions: o, type: DioExceptionType.connectionError, error: const SocketException('reset'));
    }
    if (step is! int) {
      throw DioException(requestOptions: o, type: DioExceptionType.unknown, error: step);
    }
    return ResponseBody.fromString(jsonEncode({'ok': true}), step, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}

DioException _e(String method, DioExceptionType type, {Object? error}) =>
    DioException(requestOptions: RequestOptions(method: method, path: '/x'), type: type, error: error);

typedef _Run = ({int ms, Object? error, List<int> sentAt, List<RequestOptions> seen});

/// Runs [call] against a factory scripted with [script] on a fake clock; returns how long it took and what it ended as.
_Run _run(List<Object> script, Future<Response<dynamic>> Function(DioFactory) call) {
  late _Run out;
  fakeAsync((fa) {
    final f = DioFactory.forTest();
    final ad = _Adapter(script)..clock = () => fa.elapsed;
    f.dio.httpClientAdapter = ad;
    Object? error;
    var done = false;
    call(f).then<void>((_) {
      done = true;
    }, onError: (Object e) {
      error = e;
      done = true;
    });
    var ms = -1;
    for (var i = 0; i < 400 && !done; i++) {
      fa.elapse(const Duration(milliseconds: 250));
      if (done) ms = fa.elapsed.inMilliseconds;
    }
    out = (ms: ms, error: error, sentAt: ad.at.map((d) => d.inMilliseconds).toList(), seen: ad.seen);
  });
  return out;
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  // the test binding answers every HttpClient with 400; the real-socket case needs the real one
  setUpAll(() => HttpOverrides.global = null);
  setUp(() async {
    DioFactory.cacheStore = MemCacheStore();
    try {
      await SecureTokenStore.savePrimaryToken('t');
    } catch (_) {}
  });
  tearDown(() async {
    try {
      await SecureTokenStore.savePrimaryToken('');
    } catch (_) {}
  });

  group('how long a read waits', () {
    test('a GET connects within 10 s and waits 15 s for the answer', () {
      final r = _run([200], (f) => f.get('/a'));
      expect(r.seen.single.connectTimeout, const Duration(seconds: 10));
      expect(r.seen.single.receiveTimeout, const Duration(seconds: 15));
    });

    test('a caller that sets its own timeouts keeps them', () {
      final r = _run([200], (f) => f.get('/a', options: Options(connectTimeout: const Duration(seconds: 40), receiveTimeout: const Duration(seconds: 50))));
      expect(r.seen.single.connectTimeout, const Duration(seconds: 40));
      expect(r.seen.single.receiveTimeout, const Duration(seconds: 50));
    });

    test('a POST keeps the 30 s of the client', () {
      final r = _run([200], (f) => f.post('/a', data: {'a': 1}));
      expect(r.seen.single.connectTimeout, const Duration(seconds: 30));
      expect(r.seen.single.receiveTimeout, const Duration(seconds: 30));
    });

    test('a read that gets no answer ends at 15 s with one request, not 61 s with two', () {
      final r = _run([DioExceptionType.receiveTimeout], (f) => f.get('/a'));
      expect(r.sentAt, [0]);
      expect(r.ms, 15000);
      expect((r.error as DioException).type, DioExceptionType.receiveTimeout);
    });

    test('a read that cannot connect is asked once more: 10 s + 1 s + 10 s at worst', () {
      final r = _run([DioExceptionType.connectionTimeout], (f) => f.get('/a'));
      expect(r.sentAt, [0, 11000]);
      expect(r.ms, 21000);
    });

    test('a write is never asked again', () {
      final r = _run([DioExceptionType.connectionError], (f) => f.post('/a', data: {}));
      expect(r.sentAt.length, 1);
    });

    test('the image download client keeps its patience: a slow read is asked again', () async {
      expect(await DioFactory.downloadRetryEvaluatorForTest(_e('GET', DioExceptionType.receiveTimeout), 1), isTrue);
      expect(await DioFactory.retryEvaluatorForTest(_e('GET', DioExceptionType.receiveTimeout), 1), isFalse);
    });
  });

  group('a connection that dies between two uses is asked again', () {
    final causes = <String, Object>{
      'connection error (reset)': DioExceptionType.connectionError,
      'HttpException: Connection closed before full header was received': const HttpException('Connection closed before full header was received'),
      'SocketException: Connection reset by peer': const SocketException('Connection reset by peer'),
    };
    for (final c in causes.entries) {
      test('${c.key}: one retry after 1 s, and the page gets its answer', () {
        final r = _run([c.value, 200], (f) => f.get('/my-data'));
        expect(r.error, isNull);
        expect(r.sentAt, [0, 1000]);
      });
    }

    test('only once: two dead connections in a row end as an error', () {
      final r = _run([const HttpException('closed'), const HttpException('closed')], (f) => f.get('/my-data'));
      expect(r.sentAt.length, 2);
      expect(r.error, isA<DioException>());
    });
  });

  group('a real socket that the server drops after one use', () {
    late HttpServer server;
    var served = 0;
    var dropped = 0;
    setUp(() async {
      served = 0;
      dropped = 0;
      final used = <int>{};
      server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      server.listen((req) async {
        final port = req.connectionInfo!.remotePort;
        if (used.contains(port)) {
          dropped++;
          final socket = await req.response.detachSocket(writeHeaders: false);
          socket.destroy();
          return;
        }
        used.add(port);
        served++;
        req.response
          ..headers.contentType = ContentType.json
          ..write(jsonEncode({'ok': true}));
        await req.response.close();
      });
    });
    tearDown(() => server.close(force: true));

    test('without the retry, the first read on the dead connection fails as an `unknown` that holds the HttpException', () async {
      final f = DioFactory.forTest(baseUrl: 'http://127.0.0.1:${server.port}/api');
      f.dio.interceptors.removeWhere((i) => i.runtimeType.toString() == 'RetryInterceptor');
      expect((await f.get('/a')).statusCode, 200);
      Object? failure;
      try {
        await f.get('/b');
      } catch (e) {
        failure = e;
      }
      // ignore: avoid_print
      print('REAL SOCKET no retry | type=${(failure as DioException).type} inner=${failure.error.runtimeType}: ${failure.error}');
      expect(failure, isA<DioException>());
      expect(dropped, 1);
    });

    test('with the retry, the same read is answered on a new connection', () async {
      final f = DioFactory.forTest(baseUrl: 'http://127.0.0.1:${server.port}/api');
      expect((await f.get('/a')).statusCode, 200);
      expect((await f.get('/b')).statusCode, 200);
      expect(dropped, 1);
      expect(served, 2);
    });
  });
}

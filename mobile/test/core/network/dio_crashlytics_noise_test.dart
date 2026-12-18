// What a failed request leaves in Crashlytics, through the real interceptor of DioFactory: an issue only for a fault of the server
// (500, any 5xx but 502/503/504), a status the contract does not have, a body that did not parse, a bad certificate. The phone's
// network, a cancel, the answers the app handles (400/401/403/404/409/422/429/505) and a deploy (502/503/504) are a log line next
// to any real crash, and a request can opt out with `extra['crashlytics'] = false`. Nothing sent carries the query (user ids).
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart' hide FormatException;
import 'package:general/src/core/network/crash_report_rule.dart';

import '../../support/crashlytics_channel.dart';

/// A bad response with no status at all (no `Response` in the exception).
const _noStatus = #noStatus;

/// Answers every request with [step]: an HTTP status, a [DioExceptionType], [_noStatus], or an error carried inside an `unknown`.
class _Adapter implements HttpClientAdapter {
  _Adapter(this.step);
  final Object step;
  var fetches = 0;

  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? s, Future<void>? c) async {
    fetches++;
    final step = this.step;
    if (step == _noStatus) throw DioException(requestOptions: o, type: DioExceptionType.badResponse);
    if (step is DioExceptionType) {
      throw DioException(requestOptions: o, type: step, error: step == DioExceptionType.connectionError ? const SocketException('Failed host lookup') : null);
    }
    if (step is int) {
      return ResponseBody.fromString('{"message":"x"}', step, headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      });
    }
    throw DioException(requestOptions: o, type: DioExceptionType.unknown, error: step);
  }

  @override
  void close({bool force = false}) {}
}

/// Sends one POST (a POST is never retried, so one failure is one report) that ends as [step]; answers the failure.
Future<DioException?> _fail(Object step, {Map<String, dynamic>? extra}) async {
  final f = DioFactory.forTest();
  f.dio.httpClientAdapter = _Adapter(step);
  DioException? failure;
  try {
    await f.dio.post('/badges/shown?user_ids[]=12', options: Options(extra: extra));
  } on DioException catch (e) {
    failure = e;
  }
  await CrashlyticsChannel.settle();
  return failure;
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(CrashlyticsChannel.install);

  setUp(() {
    CrashlyticsChannel.clear();
    // on the welcome screen a 401/505 is not a session that ended (that path signs out and reports nothing): it reaches the report
    NavObserver.currentRoute.value = Routes.welcome;
  });

  List<String> issues() => CrashlyticsChannel.issues;
  List<String> logs() => CrashlyticsChannel.logs;

  group('not an issue, a log line', () {
    for (final status in [400, 401, 403, 404, 409, 422, 429, 502, 503, 504, 505]) {
      test('status $status', () async {
        final e = await _fail(status);
        expect(issues(), isEmpty);
        expect(logs(), ['dio badResponse $status: POST /api/badges/shown']);
        expect(NetworkCrashRule.needsIssue(e!), isFalse, reason: 'whoever catches it does not make it an issue either');
      });
    }

    for (final type in [
      DioExceptionType.connectionTimeout,
      DioExceptionType.sendTimeout,
      DioExceptionType.receiveTimeout,
      DioExceptionType.connectionError,
      DioExceptionType.cancel,
    ]) {
      test('the phone\'s network: ${type.name}', () async {
        await _fail(type);
        expect(issues(), isEmpty);
        expect(logs(), ['dio ${type.name}: POST /api/badges/shown'], reason: 'the query (user ids) stays out of the log');
      });
    }

    test('no connection inside an unknown (an IOException)', () async {
      await _fail(const HttpException('Connection closed before full header was received'));
      expect(issues(), isEmpty);
      expect(logs(), hasLength(1));
    });

    test('a 500 of a request that opted out (extra crashlytics = false)', () async {
      final e = await _fail(500, extra: {'crashlytics': false});
      expect(issues(), isEmpty);
      expect(logs(), ['dio badResponse 500: POST /api/badges/shown']);
      expect(NetworkCrashRule.needsIssue(e!), isFalse);
    });
  });

  group('an issue of its own', () {
    for (final status in [500, 501, 507, 405, 413, 415]) {
      test('status $status', () async {
        await _fail(status);
        expect(issues(), ['recordError']);
        expect(logs(), isEmpty);
      });
    }

    test('the endpoint key of an issue is the path only: no query, no user ids', () async {
      await _fail(500);
      expect(issues(), ['recordError']);
      expect(CrashlyticsChannel.keys['api_endpoint'], '/api/badges/shown');
      expect(CrashlyticsChannel.keys.values.join(' '), isNot(contains('user_ids')));
    });

    test('a recorded failure is not recorded again by whoever catches it', () async {
      final e = await _fail(500);
      expect(issues(), ['recordError']);
      expect(NetworkCrashRule.needsIssue(e!), isFalse);
    });

    test('a GET answered 500 twice (the retry of the HTTP layer) is ONE issue', () async {
      final f = DioFactory.forTest();
      final adapter = _Adapter(500);
      f.dio.httpClientAdapter = adapter;
      try {
        await f.dio.get('/badges/shown?user_ids[]=12');
      } on DioException {
        // the failure itself is not under test
      }
      await CrashlyticsChannel.settle();
      expect(adapter.fetches, 2, reason: 'the read was asked again once');
      expect(issues(), ['recordError'], reason: 'the retry comes back through the interceptor with the same options');
    });

    test('a bad response with no status at all', () async {
      await _fail(_noStatus);
      expect(issues(), ['recordError']);
    });

    test('a body that did not parse (FormatException inside an unknown)', () async {
      // the app has a FormatException of its own (NetworkExceptions); the transformer throws the one of dart:core
      await _fail(const FormatException('Unexpected character'));
      expect(issues(), ['recordError']);
    });

    test('a bad certificate', () async {
      await _fail(DioExceptionType.badCertificate);
      expect(issues(), ['recordError']);
    });

    test('a request that opts in explicitly is reported as any other', () async {
      await _fail(500, extra: {'crashlytics': true});
      expect(issues(), ['recordError']);
    });

    test('a DioException that never went through the interceptor and is an issue still needs one; any other error too', () {
      final raw = DioException(
        requestOptions: RequestOptions(path: '/x'),
        type: DioExceptionType.badResponse,
        response: Response(requestOptions: RequestOptions(path: '/x'), statusCode: 500),
      );
      expect(NetworkCrashRule.needsIssue(raw), isTrue);
      expect(NetworkCrashRule.needsIssue(StateError('x')), isTrue);
    });
  });
}

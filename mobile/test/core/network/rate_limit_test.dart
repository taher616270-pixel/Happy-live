import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/network/network_exceptions.dart';

Response<dynamic> _r(int status, {Map<String, List<String>> headers = const {}, Object? data}) => Response(
      requestOptions: RequestOptions(path: '/x'),
      statusCode: status,
      headers: Headers.fromMap(headers),
      data: data,
    );

DioException _e(String method, Response<dynamic> r) =>
    DioException(requestOptions: RequestOptions(path: '/x', method: method), response: r, type: DioExceptionType.badResponse);

void main() {
  test('a 429 with no words is said in words and carries the wait the server asked for', () {
    final e = NetworkExceptions.handleResponse(_r(429, headers: {'retry-after': ['7']}, data: '<html></html>'));
    expect(e, isA<TooManyRequests>());
    expect((e as TooManyRequests).error, StringManager.errTooManyRequests);
    expect(e.retryAfter, const Duration(seconds: 7));
  });

  test('a 429 with the server own message keeps it; no header means no wait', () {
    final e = NetworkExceptions.handleResponse(_r(429, data: {'message': 'Slow down'})) as TooManyRequests;
    expect(e.error, 'Slow down');
    expect(e.retryAfter, isNull);
  });

  test('Retry-After reads seconds and an HTTP date, and ignores nonsense', () {
    final now = DateTime.utc(2026, 11, 3, 12);
    Duration? of(String v) => NetworkExceptions.retryAfterOf(_r(429, headers: {'retry-after': [v]}), now: now);
    expect(of('30'), const Duration(seconds: 30));
    expect(of('Tue, 03 Nov 2026 12:00:45 GMT'), const Duration(seconds: 45));
    expect(of('Tue, 03 Nov 2026 11:00:00 GMT'), Duration.zero);
    expect(of('soon'), isNull);
    expect(of('-5'), isNull);
  });

  test('a read is retried after a short Retry-After, not after a long one, and a write never', () async {
    final short = _r(429, headers: {'retry-after': ['0']});
    final long = _r(429, headers: {'retry-after': ['${DioFactory.maxRetryAfter.inSeconds + 1}']});
    expect(await DioFactory.retryEvaluatorForTest(_e('GET', short), 1), isTrue);
    expect(await DioFactory.retryEvaluatorForTest(_e('GET', long), 1), isFalse);
    expect(await DioFactory.retryEvaluatorForTest(_e('POST', short), 1), isFalse);
  });
}

import 'package:dio_cache_interceptor/dio_cache_interceptor.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

class _Adapter implements HttpClientAdapter {
  RequestOptions? seen;

  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<List<int>>? requestStream, Future<void>? cancelFuture) async {
    seen = options;
    return ResponseBody.fromString('{}', 200, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}

// DioFactory.forTest builds the real client against a host of its own, so the test needs no API_BASE_URL build define.
DioFactory _factory(_Adapter adapter) {
  final factory = DioFactory.forTest();
  factory.dio.httpClientAdapter = adapter;
  return factory;
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    DioFactory.cacheStore = MemCacheStore();
  });

  test('put hands the caller\'s cancel token to the request', () async {
    final adapter = _Adapter();
    final factory = _factory(adapter);
    final token = CancelToken();

    await factory.put('/i18n/x', data: {'a': 1}, cancelToken: token);

    expect(adapter.seen!.cancelToken, same(token));
  });

  test('put without a token still uses the factory\'s own', () async {
    final adapter = _Adapter();
    final factory = _factory(adapter);

    await factory.put('/i18n/x', data: {'a': 1});

    expect(adapter.seen!.cancelToken, same(factory.cancelToken));
  });
}

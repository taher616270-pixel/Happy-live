import 'package:dio_cache_interceptor/dio_cache_interceptor.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/data_source/email_auth_remote_data_source.dart';
import 'package:general/src/features/auth/domain/entities/email_auth_params.dart';
import 'package:general/src/features/setting/data/data_source/remote_data_source.dart';

import '../../support/recording_adapter.dart';

DioFactory _factory(RecordingAdapter adapter) {
  DioFactory.cacheStore = MemCacheStore();
  final factory = DioFactory.forTest();
  factory.dio.httpClientAdapter = adapter;
  return factory;
}

Future<void> _token(String token) async {
  try {
    await SecureTokenStore.savePrimaryToken(token);
  } catch (_) {}
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() => _token('t'));
  tearDown(() => _token(''));

  group('delete account', () {
    test('goes out as POST /account/delete with the reason and the note', () async {
      final adapter = RecordingAdapter(body: {'message': 'bye'});
      final source = RemoteDataSource(dioFactory: _factory(adapter));
      expect(await source.deleteAccount(reasonId: 4, note: '  too many emails '), 'bye');
      expect(adapter.seen.single.method, 'POST');
      expect(adapter.seen.single.uri.path, endsWith('/account/delete'));
      expect(adapter.bodies.single, {'reason_id': 4, 'note': 'too many emails'});
    });

    test('with neither, the body carries neither', () async {
      final adapter = RecordingAdapter(body: {'message': 'bye'});
      await RemoteDataSource(dioFactory: _factory(adapter)).deleteAccount(note: '   ');
      expect(adapter.bodies.single, <String, Object?>{});
    });
  });

  test('a missing user: the unified 404 body reaches the screen as its message', () async {
    final adapter = RecordingAdapter(status: 404, body: {
      'success': false,
      'ok': false,
      'code': 'common.not_found',
      'message': 'User not found',
    });
    final factory = _factory(adapter);
    Object? caught;
    try {
      await factory.get('/users/99999', queryParameters: {'is_visit': true});
    } catch (e) {
      caught = e;
    }
    final failure = NetworkExceptions.getDioException(caught);
    expect(failure, isA<NotFound>());
    expect(failure.serverCode, 'common.not_found');
    expect(NetworkExceptions.getErrorMessage(failure), 'User not found');
  });

  test('email sign-up always carries X-Device-Token', () async {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
      const MethodChannel('com.di1shuai.flutter/platform_device_id'),
      (call) async => 'device-1',
    );
    addTearDown(() => TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(const MethodChannel('com.di1shuai.flutter/platform_device_id'), null));
    final adapter = RecordingAdapter(body: {'message': 'sent'});
    final source = EmailAuthRemoteDataSourceImp(dio: _factory(adapter));
    await source.register(const EmailCredentials(email: 'a@b.co', password: 'secret123'));
    expect(adapter.seen.single.method, 'POST');
    expect(adapter.seen.single.uri.path, endsWith('/auth/email/register'));
    expect(adapter.seen.single.headers['X-Device-Token'], 'device-1');
  });

  test('every request names its language, also when the caller passes its own options and after a language change', () async {
    final adapter = RecordingAdapter();
    final factory = _factory(adapter);
    await factory.get('/a');
    await factory.post('/b', options: Options(contentType: Headers.formUrlEncodedContentType), data: {'x': 1});
    factory.updateLanguageHeader('ar');
    await factory.get('/c');
    expect(adapter.seen[0].headers['X-localization'], isNotEmpty);
    expect(adapter.seen[1].headers['X-localization'], isNotEmpty);
    expect(adapter.seen[2].headers['X-localization'], 'ar');
  });
}

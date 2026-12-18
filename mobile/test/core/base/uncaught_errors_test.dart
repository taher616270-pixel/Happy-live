// The app's last error handlers (PlatformDispatcher.onError and the zone guard of main) follow the rule of the HTTP layer for a
// failed request nobody caught: no issue for the phone's network, an answer the app handles or a deploy (a log line instead), and
// none for one the interceptor already recorded. Any other error is still recorded.
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/uncaught_errors.dart';
import 'package:general/src/core/index.dart';

import '../../support/crashlytics_channel.dart';

DioException _http(int status, {Map<String, dynamic>? extra}) {
  final o = RequestOptions(path: '/badges/shown?user_ids[]=12', baseUrl: 'http://test.invalid/api', method: 'GET', extra: extra);
  return DioException(requestOptions: o, type: DioExceptionType.badResponse, response: Response(requestOptions: o, statusCode: status));
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(CrashlyticsChannel.install);
  setUp(CrashlyticsChannel.clear);

  final handlers = <String, Future<void> Function(Object error, {bool firebaseReady})>{
    'PlatformDispatcher.onError': (error, {firebaseReady = true}) async {
      expect(UncaughtErrors.platform(error, StackTrace.current, firebaseReady: firebaseReady), isTrue);
      await CrashlyticsChannel.settle();
    },
    'zone guard': (error, {firebaseReady = true}) async {
      UncaughtErrors.zone(error, StackTrace.current, firebaseReady: firebaseReady);
      await CrashlyticsChannel.settle();
    },
  };

  handlers.forEach((name, handle) {
    group(name, () {
      for (final status in [404, 503]) {
        test('an uncaught $status is a log line, not an issue', () async {
          await handle(_http(status));
          expect(CrashlyticsChannel.issues, isEmpty);
          expect(CrashlyticsChannel.logs, ['dio badResponse $status: GET /api/badges/shown']);
        });
      }

      test('an uncaught connection error is a log line, not an issue', () async {
        await handle(DioException(requestOptions: RequestOptions(path: '/x', method: 'GET'), type: DioExceptionType.connectionError));
        expect(CrashlyticsChannel.issues, isEmpty);
        expect(CrashlyticsChannel.logs, hasLength(1));
      });

      test('a 500 the interceptor already recorded is not recorded twice', () async {
        await handle(_http(500, extra: {'crashlytics_recorded': true}));
        expect(CrashlyticsChannel.issues, isEmpty);
      });

      test('a 500 nobody recorded (a client without the interceptor) is an issue', () async {
        await handle(_http(500));
        expect(CrashlyticsChannel.issues, ['recordError']);
        if (name == 'zone guard') expect(CrashlyticsChannel.fatal, [false], reason: 'a request that reached the zone was survived');
      });

      test('an error that is no request is recorded as before: a fatal one', () async {
        await handle(StateError('a real fault'));
        expect(CrashlyticsChannel.issues, ['recordError']);
        expect(CrashlyticsChannel.fatal, [true]);
      });

      test('with Crashlytics off nothing is sent', () async {
        await handle(StateError('a real fault'), firebaseReady: false);
        await handle(_http(404), firebaseReady: false);
        expect(CrashlyticsChannel.issues, isEmpty);
        expect(CrashlyticsChannel.logs, isEmpty);
      });
    });
  });
}

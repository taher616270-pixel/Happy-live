import 'dart:async';
import 'dart:convert';

import 'package:dio_cache_interceptor/dio_cache_interceptor.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import '../ui/conversation_kit_helpers.dart';

/// Answers each request from a script: a status and a body, a lost connection, or a wait that a cancel can cut short.
class _Scripted implements HttpClientAdapter {
  _Scripted(this.reply);

  final Future<ResponseBody> Function(RequestOptions options, Future<void>? cancelFuture) reply;
  final seen = <RequestOptions>[];
  final _arrived = Completer<void>();

  /// Completes the moment the first request reaches the adapter, so a test waits for that instead of a clock.
  Future<void> get arrived => _arrived.future;

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) {
    seen.add(options);
    if (!_arrived.isCompleted) _arrived.complete();
    return reply(options, cancelFuture);
  }

  @override
  void close({bool force = false}) {}
}

ResponseBody _json(int status, Object body, {Map<String, List<String>>? headers}) => ResponseBody.fromString(
      jsonEncode(body),
      status,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
        ...?headers,
      },
    );

ApiClient _client(_Scripted adapter) {
  final factory = DioFactory.forTest();
  factory.dio.httpClientAdapter = adapter;
  return ApiClient(factory);
}

Future<NetworkExceptions> _failureOf(ApiClient client, {String method = 'post'}) async {
  final result = method == 'get' ? await client.get('https://example.test/a') : await client.post('https://example.test/a');
  return result.swap().getOrElse(() => throw StateError('expected a failure'));
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() async {
    DioFactory.cacheStore = MemCacheStore();
    try {
      await SecureTokenStore.savePrimaryToken('t');
    } catch (_) {
      // no secure storage in a unit run: the request still goes out, signed out
    }
  });

  group('ApiClient answers in one shape', () {
    test('a 200 is Right with the body', () async {
      final client = _client(_Scripted((_, __) async => _json(200, {'data': 7})));
      final result = await client.get('https://example.test/a');
      expect(result.isRight(), isTrue);
      expect(result.getOrElse(() => throw StateError('left')).data['data'], 7);
    });

    test('every verb goes out as itself', () async {
      final adapter = _Scripted((_, __) async => _json(200, {}));
      final client = _client(adapter);
      await client.get('https://example.test/a');
      await client.post('https://example.test/a');
      await client.put('https://example.test/a');
      await client.patch('https://example.test/a');
      await client.delete('https://example.test/a');
      expect(adapter.seen.map((r) => r.method), ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']);
    });

    test('422 with the server shape is a validation failure, with its text and fields', () async {
      final f = await _failureOf(_client(_Scripted((_, __) async => _json(422, {
            'code': 'validation_failed',
            'message': 'Name is too short',
            'fields': {'name': ['too short']},
          }))));
      expect(f.kind, FailureKind.validation);
      expect(f.message, 'Name is too short');
      expect(f.serverCode, 'validation_failed');
      expect(f.fields['name'], ['too short']);
    });

    test('400, 403 and 409 are validation: the message says what to change', () async {
      for (final status in [400, 403, 409]) {
        final f = await _failureOf(_client(_Scripted((_, __) async => _json(status, {'message': 'nope $status'}))));
        expect(f.kind, FailureKind.validation, reason: '$status');
        expect(f.message, 'nope $status');
      }
    });

    test('500 and 503 are server failures; a retry is offered', () async {
      for (final status in [500, 503]) {
        final f = await _failureOf(_client(_Scripted((_, __) async => _json(status, {'message': 'down'}))));
        expect(f.kind, FailureKind.server, reason: '$status');
        expect(f.canRetry, isTrue);
      }
    });

    test('404 and 429 are server failures too, 429 keeps its Retry-After', () async {
      final nf = await _failureOf(_client(_Scripted((_, __) async => _json(404, {'message': 'gone'}))));
      expect(nf.kind, FailureKind.server);
      final tm = await _failureOf(_client(_Scripted((_, __) async => _json(429, {'message': 'slow down'}, headers: {'retry-after': ['30']}))));
      expect(tm.kind, FailureKind.server);
      expect((tm as TooManyRequests).retryAfter, const Duration(seconds: 30));
    });

    test('a 401 is an auth failure and offers no retry', () async {
      // on the welcome screen the 401 teardown (secure storage, navigation) does not run
      NavObserver.currentRoute.value = Routes.welcome;
      addTearDown(() => NavObserver.currentRoute.value = '');
      final f = await _failureOf(_client(_Scripted((_, __) async => _json(401, {'message': 'Unauthenticated'}))));
      expect(f.kind, FailureKind.auth);
      expect(f.canRetry, isFalse);
    });

    test('a connection that never answered is a network failure, in the translated wording', () async {
      final f = await _failureOf(_client(_Scripted((o, _) async {
        throw DioException.connectionError(requestOptions: o, reason: 'no route');
      })));
      expect(f.kind, FailureKind.network);
      expect(f.canRetry, isTrue);
      expect(f.message, FailureMessage.noInternetConnection.tr());
    });

    test('a timeout is a network failure', () async {
      final f = await _failureOf(_client(_Scripted((o, _) async {
        throw DioException.connectionTimeout(timeout: const Duration(seconds: 1), requestOptions: o);
      })));
      expect(f.kind, FailureKind.network);
    });

    test('an answer that is not the API JSON still reads as words, not an empty toast', () async {
      final f = await _failureOf(_client(_Scripted((_, __) async => ResponseBody.fromString('<html>502</html>', 502))));
      expect(f.kind, FailureKind.server);
      expect(f.message, isNotEmpty);
    });
  });

  group('RequestScope', () {
    // A request that waits until it is cancelled, then ends the way Dio ends a cancelled one.
    _Scripted waiting() => _Scripted((o, cancelFuture) async {
          await cancelFuture;
          throw DioException.requestCancelled(requestOptions: o, reason: 'cancelled');
        });

    final verbs = <String, ResultFuture<Response<dynamic>> Function(ApiClient, RequestScope)>{
      'get': (c, s) => c.get('https://example.test/slow', scope: s),
      'post': (c, s) => c.post('https://example.test/slow', scope: s),
      'put': (c, s) => c.put('https://example.test/slow', scope: s),
      'patch': (c, s) => c.patch('https://example.test/slow', scope: s),
      'delete': (c, s) => c.delete('https://example.test/slow', scope: s),
    };

    for (final verb in verbs.entries) {
      test('cancelling the scope ends a ${verb.key} as a cancelled failure with nothing to show', () async {
        final adapter = waiting();
        final scope = RequestScope();
        final pending = verb.value(_client(adapter), scope);
        await adapter.arrived;
        expect(adapter.seen.single.method, verb.key.toUpperCase(), reason: 'the request is in flight');
        scope.cancel();
        final f = (await pending).swap().getOrElse(() => throw StateError('expected'));
        expect(f.kind, FailureKind.cancelled);
        expect(f.message, isEmpty);
      });

      test('a ${verb.key} on a scope that was already cancelled never goes out', () async {
        final adapter = _Scripted((_, __) async => _json(200, {}));
        final scope = RequestScope()..cancel();
        final f = (await verb.value(_client(adapter), scope)).swap().getOrElse(() => throw StateError('expected'));
        expect(f.kind, FailureKind.cancelled);
        expect(adapter.seen, isEmpty);
      });

      test('a ${verb.key} with its own options still carries the scope', () async {
        final adapter = waiting();
        final scope = RequestScope();
        final client = _client(adapter);
        final pending = switch (verb.key) {
          'get' => client.get('https://example.test/slow', options: Options(extra: {'keep': 1}), scope: scope),
          'post' => client.post('https://example.test/slow', options: Options(extra: {'keep': 1}), scope: scope),
          'put' => client.put('https://example.test/slow', options: Options(extra: {'keep': 1}), scope: scope),
          'patch' => client.patch('https://example.test/slow', options: Options(extra: {'keep': 1}), scope: scope),
          _ => client.delete('https://example.test/slow', options: Options(extra: {'keep': 1}), scope: scope),
        };
        await adapter.arrived;
        expect(adapter.seen.single.extra['keep'], 1);
        scope.cancel();
        expect((await pending).isLeft(), isTrue);
      });
    }

    test('cancel twice is harmless, and a scope that was not cancelled lets the request pass', () async {
      final client = _client(_Scripted((_, __) async => _json(200, {})));
      final scope = RequestScope();
      expect((await client.post('https://example.test/a', scope: scope)).isRight(), isTrue);
      scope.cancel();
      scope.cancel();
      expect(scope.token.isCancelled, isTrue);
    });
  });

  group('FailureKind', () {
    test('every exception class lands in a kind', () {
      expect(const NoInternetConnection().kind, FailureKind.network);
      expect(const RequestTimeout().kind, FailureKind.network);
      expect(const SendTimeout().kind, FailureKind.network);
      expect(const RequestCancelled().kind, FailureKind.cancelled);
      expect(const UnauthorizedRequest('x').kind, FailureKind.auth);
      expect(const AnotherDeviceLoggedIn('x').kind, FailureKind.auth);
      expect(const PasswordWrong('x').kind, FailureKind.auth);
      expect(const BadRequest('x').kind, FailureKind.validation);
      expect(const UnprocessableEntity('x').kind, FailureKind.validation);
      expect(const Conflict('x').kind, FailureKind.validation);
      expect(const InternalServerError('x').kind, FailureKind.server);
      expect(const ServiceUnavailable().kind, FailureKind.server);
      expect(const UnexpectedError().kind, FailureKind.server);
      expect(const UnableToProcess().kind, FailureKind.server);
      expect(const NotFound('x').kind, FailureKind.server);
    });
  });

  group('logSwallowed', () {
    late List<String> lines;
    late DebugPrintCallback saved;

    setUp(() {
      resetSwallowedForTest();
      lines = [];
      saved = debugPrint;
      debugPrint = (message, {wrapWidth}) => lines.add(message ?? '');
    });
    tearDown(() => debugPrint = saved);

    test('writes a spot the first time and then every 50th, so a loop cannot flood', () {
      for (var i = 0; i < 120; i++) {
        logSwallowed(StateError('x'), StackTrace.current, 'Test.loop');
      }
      expect(swallowedCountFor('Test.loop'), 120);
      expect(lines, hasLength(3));
      expect(lines[0], contains('(#1)'));
      expect(lines[1], contains('(#50)'));
      expect(lines[2], contains('(#100)'));
    });

    test('exactly 49 and 50 calls: the 49th is silent, the 50th is written', () {
      for (var i = 0; i < 49; i++) {
        logSwallowed(StateError('x'), null, 'Test.edge');
      }
      expect(lines, hasLength(1));
      logSwallowed(StateError('x'), null, 'Test.edge');
      expect(lines, hasLength(2));
      expect(lines.last, contains('(#50)'));
    });

    test('each spot counts on its own', () {
      logSwallowed('a', null, 'Test.one');
      logSwallowed('b', null, 'Test.two');
      logSwallowed('c', null, 'Test.one');
      expect(swallowedCountFor('Test.one'), 2);
      expect(swallowedCountFor('Test.two'), 1);
      expect(swallowedCountFor('Test.none'), 0);
      expect(lines, hasLength(2), reason: 'the first of each spot');
    });

    test('never throws, with no Crashlytics behind it', () {
      expect(() => logSwallowed('boom', null, 'Test.once'), returnsNormally);
    });
  });

  group('the error panel and toast read the failure', () {
    testWidgets('a lost connection gets the offline wording and a retry', (tester) async {
      var retried = 0;
      await tester.pumpWidget(kitHost(AppErrorView.failure(const NoInternetConnection(), onRetry: () => retried++)));
      expect(find.text(StringManager.noConnection.tr()), findsOneWidget);
      await tester.tap(find.text(StringManager.tryAgain.tr()));
      expect(retried, 1);
    });

    testWidgets('a refusal shows its own text, not the generic line', (tester) async {
      await tester.pumpWidget(kitHost(AppErrorView.failure(const UnprocessableEntity('Name is too short'))));
      expect(find.text('Name is too short'), findsOneWidget);
    });

    testWidgets('AppToast.failure shows the failure text as a danger toast', (tester) async {
      addTearDown(AppToast.resetForTest);
      late BuildContext ctx;
      await tester.pumpWidget(MaterialApp(
        home: Builder(builder: (c) {
          ctx = c;
          return const SizedBox();
        }),
      ));
      AppToast.failure(ctx, const BadRequest('Not allowed'));
      await tester.pump(const Duration(milliseconds: 400));
      expect(find.text('Not allowed'), findsOneWidget);
      final icons = tester.widgetList<Icon>(find.byType(Icon)).toList();
      expect(icons.map((i) => i.icon), contains(Icons.error_rounded), reason: 'the danger icon');
      expect(icons.map((i) => i.icon), isNot(contains(Icons.info_rounded)));
      expect(icons.firstWhere((i) => i.icon == Icons.error_rounded).color, AppRole.dangerText);
      AppToast.resetForTest();
      await tester.pump();
    });

    testWidgets('AppToast.failure shows nothing for a cancel or a ban', (tester) async {
      addTearDown(AppToast.resetForTest);
      late BuildContext ctx;
      await tester.pumpWidget(MaterialApp(
        home: Builder(builder: (c) {
          ctx = c;
          return const SizedBox();
        }),
      ));
      AppToast.failure(ctx, const RequestCancelled());
      AppToast.failure(ctx, const UserBanned(BanNotice()));
      await tester.pump(const Duration(milliseconds: 400));
      expect(find.byType(Text), findsNothing);
    });
  });
}

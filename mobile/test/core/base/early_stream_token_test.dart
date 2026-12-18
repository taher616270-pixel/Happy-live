import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/early_stream_token.dart';

void main() {
  tearDown(EarlyStreamToken.resetForTest);

  test('the request starts at start() and the screen takes the very same one: one fetch, not two', () async {
    var fetches = 0;
    final gate = Completer<String>();
    EarlyStreamToken.start('3', () {
      fetches++;
      return gate.future;
    });
    expect(fetches, 1, reason: 'started at the tap, before anything asked for it');

    final taken = EarlyStreamToken.take<String>('3');
    gate.complete('token-3');

    expect(await taken, 'token-3');
    expect(fetches, 1);
  });

  test('it is used once: the second take finds nothing', () async {
    EarlyStreamToken.start('3', () async => 'a');
    expect(EarlyStreamToken.take<String>('3'), isNotNull);
    expect(EarlyStreamToken.take<String>('3'), isNull);
  });

  test('another room never gets this room\'s token', () async {
    EarlyStreamToken.start('3', () async => 'a');
    expect(EarlyStreamToken.take<String>('4'), isNull);
    expect(await EarlyStreamToken.take<String>('3'), 'a');
  });

  test('nothing started means nothing taken, so the screen asks for its own', () {
    expect(EarlyStreamToken.take<String>('9'), isNull);
  });

  test('a request nobody takes that fails is not an unhandled error', () async {
    await runZonedGuarded(() async {
      EarlyStreamToken.start('3', () async => throw StateError('boom'));
      await Future<void>.delayed(Duration.zero);
    }, (e, s) => fail('unhandled: $e'));
  });

  test('a failure reaches whoever takes it', () async {
    EarlyStreamToken.start('3', () async => throw StateError('boom'));
    await expectLater(EarlyStreamToken.take<String>('3')!, throwsStateError);
  });

  test('discard forgets it', () {
    EarlyStreamToken.start('3', () async => 'a');
    EarlyStreamToken.discard('3');
    expect(EarlyStreamToken.take<String>('3'), isNull);
  });

  test('a request older than the ttl is not used', () {
    var at = DateTime(2026, 11, 16, 8);
    EarlyStreamToken.now = () => at;
    EarlyStreamToken.start('3', () async => 'a');

    at = at.add(EarlyStreamToken.ttl + const Duration(seconds: 1));

    expect(EarlyStreamToken.take<String>('3'), isNull);
  });

  test('a request inside the ttl is used', () {
    var at = DateTime(2026, 11, 16, 8);
    EarlyStreamToken.now = () => at;
    EarlyStreamToken.start('3', () async => 'a');

    at = at.add(const Duration(seconds: 10));

    expect(EarlyStreamToken.take<String>('3'), isNotNull);
  });

  test('a second start for the same room replaces the first: take gives the second', () async {
    EarlyStreamToken.start('3', () async => 'first');
    EarlyStreamToken.start('3', () async => 'second');
    expect(await EarlyStreamToken.take<String>('3'), 'second');
    expect(EarlyStreamToken.take<String>('3'), isNull);
  });

  test('start drops the entries that outlived the ttl (a room never taken does not pile up)', () {
    var at = DateTime(2026, 11, 16, 8);
    EarlyStreamToken.now = () => at;
    EarlyStreamToken.start('old', () async => 'a');
    at = at.add(EarlyStreamToken.ttl + const Duration(seconds: 1));
    EarlyStreamToken.start('new', () async => 'b');
    // Back to a moment when 'old' would still pass the ttl check in take: only the prune can have removed it.
    EarlyStreamToken.now = () => DateTime(2026, 11, 16, 8);
    expect(EarlyStreamToken.take<String>('old'), isNull);
    EarlyStreamToken.now = () => at;
    expect(EarlyStreamToken.take<String>('new'), isNotNull);
  });

  test('start keeps the entries still inside the ttl', () {
    var at = DateTime(2026, 11, 16, 8);
    EarlyStreamToken.now = () => at;
    EarlyStreamToken.start('a', () async => 'a');
    at = at.add(const Duration(seconds: 5));
    EarlyStreamToken.start('b', () async => 'b');
    expect(EarlyStreamToken.take<String>('a'), isNotNull);
  });
}

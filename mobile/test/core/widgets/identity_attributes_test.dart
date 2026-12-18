// The identity rows built from the attributes the session already holds: a row whose keys are all there makes no read, a missing key or an id
// the source cannot tell goes back to the batched read, a change rebuilds the row at once, and a provider that leaves/returns is followed.
import 'dart:async';

import 'package:fake_async/fake_async.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

class _Provider implements IdentityAttributeProvider {
  _Provider(this.id, this.order);
  @override
  final String id;
  @override
  final int order;
  @override
  String? get feature => null;
  final Map<String, Map<String, String>?> data = {};
  final StreamController<String> controller = StreamController<String>.broadcast(sync: true);
  @override
  Map<String, String>? attributesOf(String userId) => data[userId];
  @override
  Stream<String> get changes => controller.stream;
}

class _ThrowingProvider extends _Provider {
  _ThrowingProvider() : super('bad', 0);
  @override
  Map<String, String>? attributesOf(String userId) => throw StateError('provider broke');
}

class _Throwing extends _Provider {
  _Throwing(int order) : super('bad-$order', order);
  @override
  Map<String, String>? attributesOf(String userId) => throw StateError('provider broke');
}

late List<List<String>> _loads;

void _clear() {
  identityDataSources.clear();
  identityAttributeProviders.clear();
  IdentityDirectory.instance.reset();
  IdentityDirectory.window = const Duration(milliseconds: 5);
  IdentityDirectory.ttl = const Duration(minutes: 5);
  IdentityDirectory.attributesTtl = const Duration(hours: 1);
  IdentityDirectory.now = DateTime.now;
}

IdentityDataSource _source({Set<String> unknown = const {}}) => IdentityDataSource(
      id: 'lv',
      order: 0,
      attributeKeys: const ['lv'],
      fromAttributes: (a) => unknown.contains(a['lv']) ? null : {'level': a['lv']},
      load: (ids) async {
        _loads.add(List.of(ids));
        return {for (final i in ids) i: {'level': 'http'}};
      },
    );

Future<void> _wait([int ms = 40]) => Future<void>.delayed(Duration(milliseconds: ms));

/// Runs [body] in fake time: every wait, window and backoff is exact however busy the machine is (a real 40 ms wait read a late
/// answer as missing under a full CPU). The directory's clock follows the fake time unless the test sets its own. Nothing of the
/// test is left in the air for the next one.
void _inFakeTime(Future<void> Function() body) {
  fakeAsync((fa) {
    _clear();
    final start = DateTime(2026, 11, 21, 12);
    IdentityDirectory.now = () => start.add(fa.elapsed);
    Object? error;
    StackTrace? stack;
    var done = false;
    body().then((_) => done = true, onError: (Object e, StackTrace s) {
      error = e;
      stack = s;
      done = true;
    });
    for (var i = 0; i < 600000 && !done; i++) {
      fa.elapse(const Duration(milliseconds: 1));
    }
    _clear();
    fa.flushTimers(flushPeriodicTimers: false);
    if (error != null) Error.throwWithStackTrace(error!, stack!);
    expect(done, isTrue, reason: 'the test did not end within 10 minutes of fake time');
  });
}

Object? _level(String user) => IdentityDirectory.instance.watch(user).value['lv']?['level'];

void main() {
  setUp(() {
    _clear();
    _loads = [];
  });
  tearDown(_clear);

  test('a user whose keys are all held is built from them with zero reads', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '3,4,5'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    final watch = IdentityDirectory.instance.watch('7');
    await _wait();
    expect(watch.value['lv']!['level'], '3,4,5');
    expect(_loads, isEmpty);
  }));

  test('a covered answer has no age: asking again after the ttl is still not a read', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    var clock = DateTime(2026, 11, 17);
    IdentityDirectory.now = () => clock;
    IdentityDirectory.instance.watch('7');
    await _wait();
    clock = clock.add(const Duration(hours: 2));
    IdentityDirectory.instance.watch('7');
    await _wait();
    expect(_loads, isEmpty);
  }));

  test('a missing key goes back to the batched read, only for that user', () => _inFakeTime(() async {
    final p = _Provider('p', 0)
      ..data['1'] = {'lv': '2'}
      ..data['2'] = {'other': 'x'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    IdentityDirectory.instance.watch('1');
    final two = IdentityDirectory.instance.watch('2');
    await _wait();
    expect(_loads, [
      ['2']
    ]);
    expect(two.value['lv']!['level'], 'http');
    expect(_level('1'), '2');
  }));

  test('an id the source cannot tell from the attributes is read, and a user no provider holds is read', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['1'] = {'lv': 'new'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source(unknown: {'new'}));
    IdentityDirectory.instance.watch('1');
    IdentityDirectory.instance.watch('9');
    await _wait();
    expect(_loads.single..sort(), ['1', '9']);
  }));

  test('a source without attribute keys is still read (the row is not covered)', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['1'] = {'lv': '2'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    identityDataSources.register(IdentityDataSource(
        id: 'old',
        order: 1,
        load: (ids) async {
          _loads.add(['old', ...ids]);
          return {for (final i in ids) i: {'v': 1}};
        }));
    IdentityDirectory.instance.watch('1');
    await _wait();
    expect(_loads, [
      ['old', '1']
    ]);
  }));

  test('a change in the held attributes rebuilds the row at once, with no read', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    final watch = IdentityDirectory.instance.watch('7');
    var rebuilt = 0;
    watch.addListener(() => rebuilt++);
    await _wait();
    p.data['7'] = {'lv': '9'};
    p.controller.add('7');
    await _wait(20);
    expect(watch.value['lv']!['level'], '9');
    expect(rebuilt, 2);
    expect(_loads, isEmpty);
  }));

  test('a change that lands while the first build is in the air is not lost', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    final gate = Completer<void>();
    identityDataSources.register(IdentityDataSource(
      id: 'lv',
      order: 0,
      attributeKeys: const ['lv'],
      fromAttributes: (a) async {
        await gate.future;
        return {'level': a['lv']};
      },
      load: (ids) async => {},
    ));
    final watch = IdentityDirectory.instance.watch('7');
    watch.addListener(() {});
    await _wait();
    p.data['7'] = {'lv': '2'};
    p.controller.add('7');
    gate.complete();
    await _wait(60);
    expect(watch.value['lv']!['level'], '2');
  }));

  test('the highest order that has an answer wins; one without the user is skipped', () => _inFakeTime(() async {
    final low = _Provider('low', 1)..data['7'] = {'lv': 'low'};
    final high = _Provider('high', 5);
    identityAttributeProviders
      ..register(low)
      ..register(high);
    identityDataSources.register(_source());
    expect(_level('7'), isNull);
    await _wait();
    expect(_level('7'), 'low');
    high.data['7'] = {'lv': 'high'};
    high.controller.add('7');
    await _wait();
    expect(_level('7'), 'high');
  }));

  test('the provider going away makes the answer old (the next ask reads), coming back covers again', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    IdentityDirectory.instance.watch('7');
    await _wait();
    expect(_loads, isEmpty);
    p.data['7'] = null; // left
    final again = IdentityDirectory.instance.watch('7');
    await _wait();
    expect(_loads, [
      ['7']
    ]);
    expect(again.value['lv']!['level'], 'http');
    p.data['7'] = {'lv': '6'}; // back
    p.controller.add('7');
    await _wait(20);
    expect(_level('7'), '6');
    expect(_loads.length, 1);
  }));

  test('a source that throws while building falls back to the read', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources.register(IdentityDataSource(
      id: 'lv',
      order: 0,
      attributeKeys: const ['lv'],
      fromAttributes: (a) => throw StateError('bad'),
      load: (ids) async {
        _loads.add(List.of(ids));
        return {for (final i in ids) i: {'level': 'http'}};
      },
    ));
    final watch = IdentityDirectory.instance.watch('7');
    await _wait();
    expect(watch.value['lv']!['level'], 'http');
  }));

  IdentityDataSource oldSource() => IdentityDataSource(
      id: 'old',
      order: 1,
      load: (ids) async {
        _loads.add(List.of(ids));
        return {for (final i in ids) i: {'v': 1}};
      });

  test('a watch and a change in the same window make ONE read of that user (the change builds the attribute parts only)', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources
      ..register(_source())
      ..register(oldSource());
    final watch = IdentityDirectory.instance.watch('7');
    watch.addListener(() {});
    p.data['7'] = {'lv': '2'};
    p.controller.add('7');
    await _wait(60);
    expect(_loads, [
      ['7']
    ]);
    expect(watch.value['lv']!['level'], '2');
  }));

  test('20 changes 5ms apart make no read at all, and the read parts keep their answer', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '0'};
    identityAttributeProviders.register(p);
    identityDataSources
      ..register(_source())
      ..register(oldSource());
    final watch = IdentityDirectory.instance.watch('7');
    watch.addListener(() {});
    await _wait();
    expect(_loads.length, 1);
    for (var i = 1; i <= 20; i++) {
      p.data['7'] = {'lv': '$i'};
      p.controller.add('7');
      await _wait(5);
    }
    await _wait(30);
    expect(_loads.length, 1);
    expect(watch.value['lv']!['level'], '20');
    expect(watch.value['old']!['v'], 1);
  }));

  test('a read answer is still old after the ttl when a source of the row is not covered (not trusted as covered)', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources
      ..register(_source())
      ..register(oldSource());
    var clock = DateTime(2026, 11, 17);
    IdentityDirectory.now = () => clock;
    IdentityDirectory.instance.watch('7');
    await _wait();
    clock = clock.add(const Duration(minutes: 6));
    IdentityDirectory.instance.watch('7');
    await _wait();
    expect(_loads.length, 2);
  }));

  test('a covered answer is built again from the attributes after the cap (no read)', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    var builds = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'lv',
      order: 0,
      attributeKeys: const ['lv'],
      fromAttributes: (a) {
        builds++;
        return {'level': a['lv']};
      },
      load: (ids) async => {for (final i in ids) i: {'level': 'http'}},
    ));
    var clock = DateTime(2026, 11, 17);
    IdentityDirectory.now = () => clock;
    IdentityDirectory.instance.watch('7');
    await _wait();
    clock = clock.add(const Duration(minutes: 59));
    IdentityDirectory.instance.watch('7');
    await _wait();
    expect(builds, 1);
    clock = clock.add(const Duration(minutes: 2));
    final watch = IdentityDirectory.instance.watch('7');
    await _wait();
    expect(builds, 2);
    expect(watch.value['lv']!['level'], '1');
  }));

  test('a source registered after the row was covered makes the row be built again', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    IdentityDirectory.instance.watch('7');
    await _wait();
    expect(_loads, isEmpty);
    identityDataSources.register(oldSource());
    final watch = IdentityDirectory.instance.watch('7');
    await _wait();
    expect(_loads, [
      ['7']
    ]);
    expect(watch.value['old']!['v'], 1);
  }));

  test('a provider that sends a change when the user leaves makes the next ask read the server', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    final watch = IdentityDirectory.instance.watch('7');
    watch.addListener(() {});
    await _wait();
    p.data['7'] = null;
    p.controller.add('7');
    expect(watch.value['lv']!['level'], '1', reason: 'what is drawn stays');
    expect(_loads, isEmpty);
    IdentityDirectory.instance.watch('7');
    await _wait();
    expect(_loads, [
      ['7']
    ]);
  }));

  test('a provider that throws is reported and the user is read; one that errors on the stream is reported, not unhandled', () => _inFakeTime(() async {
    final reported = <Object>[];
    final old = FlutterError.onError;
    FlutterError.onError = (d) => reported.add(d.exception);
    addTearDown(() => FlutterError.onError = old);
    final bad = _ThrowingProvider();
    identityAttributeProviders.register(bad);
    identityDataSources.register(_source());
    final watch = IdentityDirectory.instance.watch('7');
    await _wait();
    expect(watch.value['lv']!['level'], 'http');
    expect(reported.whereType<StateError>(), isNotEmpty);
    reported.clear();
    bad.controller.addError(ArgumentError('stream broke'));
    await _wait(20);
    expect(reported.whereType<ArgumentError>().length, 1);
  }));

  test('a failed read is tried again after the backoff and is not drawn as answered', () => _inFakeTime(() async {
    IdentityDirectory.failureBackoff = const Duration(milliseconds: 40);
    final p = _Provider('p', 0)..data['7'] = {'other': 'x'};
    identityAttributeProviders.register(p);
    var calls = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'lv',
      order: 0,
      attributeKeys: const ['lv'],
      fromAttributes: (a) => {'level': a['lv']},
      load: (ids) async {
        calls++;
        if (calls == 1) throw StateError('network');
        return {for (final i in ids) i: {'level': 'http'}};
      },
    ));
    final reported = <Object>[];
    final old = FlutterError.onError;
    FlutterError.onError = (d) => reported.add(d.exception);
    addTearDown(() => FlutterError.onError = old);
    final watch = IdentityDirectory.instance.watch('7');
    watch.addListener(() {});
    await _wait(20);
    expect(watch.value, isEmpty);
    await _wait(150);
    expect(calls, 2);
    expect(watch.value['lv']!['level'], 'http');
  }));

  test('a provider removed from the registry is no longer listened to', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    IdentityDirectory.instance.watch('7');
    await _wait();
    expect(p.controller.hasListener, isTrue);
    identityAttributeProviders.clear();
    IdentityDirectory.instance.reset();
    expect(p.controller.hasListener, isFalse);
  }));

  test('reset drops the answer and builds the shown row again from what the provider holds now', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    final watch = IdentityDirectory.instance.watch('7');
    watch.addListener(() {});
    await _wait();
    p.data['7'] = {'lv': '8'};
    IdentityDirectory.instance.reset();
    expect(watch.value, isEmpty);
    await _wait();
    expect(watch.value['lv']!['level'], '8');
    expect(_loads, isEmpty);
  }));

  test('an older rebuild that lands after a newer one is dropped', () => _inFakeTime(() async {
    final p = _Provider('p', 0)..data['7'] = {'lv': '0'};
    identityAttributeProviders.register(p);
    identityDataSources.register(IdentityDataSource(
      id: 'lv',
      order: 0,
      attributeKeys: const ['lv'],
      fromAttributes: (a) async {
        if (a['lv'] == 'slow') await _wait(60);
        return {'level': a['lv']};
      },
      load: (ids) async => {},
    ));
    final watch = IdentityDirectory.instance.watch('7');
    watch.addListener(() {});
    await _wait();
    p.data['7'] = {'lv': 'slow'};
    p.controller.add('7');
    p.data['7'] = {'lv': 'fast'};
    p.controller.add('7');
    await _wait(120);
    expect(watch.value['lv']!['level'], 'fast');
  }));

  test('a provider replaced by a new one with the same id: the old one is no longer listened to', () => _inFakeTime(() async {
    final old = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(old);
    identityDataSources.register(_source());
    IdentityDirectory.instance.watch('7');
    await _wait();
    expect(old.controller.hasListener, isTrue);
    identityAttributeProviders.clear();
    final fresh = _Provider('p', 0)..data['7'] = {'lv': '2'};
    identityAttributeProviders.register(fresh);
    IdentityDirectory.instance.watch('7');
    expect(old.controller.hasListener, isFalse);
    expect(fresh.controller.hasListener, isTrue);
  }));

  test('a row where one user is covered and another is read: the read one is not trusted as covered after the ttl', () => _inFakeTime(() async {
    final p = _Provider('p', 0)
      ..data['1'] = {'lv': '2'}
      ..data['2'] = {'other': 'x'};
    identityAttributeProviders.register(p);
    identityDataSources.register(_source());
    var clock = DateTime(2026, 11, 17);
    IdentityDirectory.now = () => clock;
    await _wait(20); // rows of earlier tests that are still shown ask first
    _loads.clear();
    IdentityDirectory.instance.watch('1');
    IdentityDirectory.instance.watch('2');
    await _wait();
    expect(_loads, [
      ['2']
    ]);
    clock = clock.add(const Duration(minutes: 6));
    IdentityDirectory.instance.watch('1');
    IdentityDirectory.instance.watch('2');
    await _wait();
    expect(_loads, [
      ['2'],
      ['2']
    ], reason: 'the covered user is not read again, the read one is (its answer is older than the ttl)');
  }));

  test('reset forgets a change that arrived while the old read was in the air: the new read does not rebuild again', () => _inFakeTime(() async {
    var builds = 0;
    final p = _Provider('p', 0)..data['7'] = {'lv': '1'};
    identityAttributeProviders.register(p);
    identityDataSources.register(IdentityDataSource(
      id: 'lv',
      order: 0,
      attributeKeys: const ['lv'],
      fromAttributes: (a) {
        builds++;
        return {'level': a['lv']};
      },
      load: (ids) async => {},
    ));
    final watch = IdentityDirectory.instance.watch('7');
    void shown() {}
    watch.addListener(shown);
    addTearDown(() => watch.removeListener(shown));
    p.controller.add('7'); // while the first ask is in the air: the slot is marked dirty
    IdentityDirectory.instance.reset();
    await _wait(40);
    expect(watch.value['lv']!['level'], '1');
    expect(builds, 1);
  }));

  test('reset cancels the ask that was waiting for its window: the new ask goes out a whole window after the reset', () => _inFakeTime(() async {
    IdentityDirectory.window = const Duration(milliseconds: 300);
    identityDataSources.register(_source());
    await _wait(20); // rows of earlier tests that are still shown ask first
    _loads.clear();
    List<String> asked() => [for (final l in _loads) ...l.where((id) => id == 'window-user')];
    final watch = IdentityDirectory.instance.watch('window-user');
    void shown() {}
    watch.addListener(shown);
    addTearDown(() => watch.removeListener(shown));
    await _wait(150);
    IdentityDirectory.instance.reset();
    await _wait(250); // 400 ms after the first ask, 250 after the reset: the old timer would have fired by now
    expect(asked(), isEmpty);
    await _wait(150);
    expect(asked(), ['window-user']);
  }));

  test('a provider that throws does not hide the ones below it: the next one answers, no read, the error is reported', () => _inFakeTime(() async {
    final reported = <Object>[];
    final old = FlutterError.onError;
    FlutterError.onError = (d) => reported.add(d.exception);
    addTearDown(() => FlutterError.onError = old);
    final good = _Provider('good', -1)..data['7'] = {'lv': '4'};
    identityAttributeProviders
      ..register(good)
      ..register(_Throwing(9));
    identityDataSources.register(_source());
    final watch = IdentityDirectory.instance.watch('7');
    await _wait();
    expect(watch.value['lv']!['level'], '4');
    expect(_loads, isEmpty);
    expect(reported.whereType<StateError>(), isNotEmpty);
  }));

  test('reset asks again at once for a user whose failed read was waiting out the backoff', () => _inFakeTime(() async {
    IdentityDirectory.failureBackoff = const Duration(seconds: 30);
    var calls = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'lv',
      order: 0,
      load: (ids) async {
        if (ids.contains('retry-user')) calls++;
        if (calls == 1) throw StateError('network');
        return {for (final i in ids) i: {'level': 'http'}};
      },
    ));
    final reported = <Object>[];
    final old = FlutterError.onError;
    FlutterError.onError = (d) => reported.add(d.exception);
    addTearDown(() => FlutterError.onError = old);
    final watch = IdentityDirectory.instance.watch('retry-user');
    void shown() {}
    watch.addListener(shown);
    addTearDown(() => watch.removeListener(shown));
    await _wait(60);
    expect(calls, 1);
    expect(watch.value, isEmpty);
    IdentityDirectory.instance.reset();
    await _wait(60);
    expect(calls, 2, reason: 'the backoff belongs to the old account; the new one is not made to wait');
    expect(watch.value['lv']!['level'], 'http');
  }));

  test('the name colour is read from ncolor, then the older key', () {
    expect(IdentityAttributeKeys.nameColorOf({'ncolor': '#ff0000', 'name_color_name': 'x'}), '#ff0000');
    expect(IdentityAttributeKeys.nameColorOf({'name_color_name': 'gold'}), 'gold');
    expect(IdentityAttributeKeys.nameColorOf({'ncolor': ''}), '');
  });
}

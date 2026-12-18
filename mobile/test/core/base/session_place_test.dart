import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/session_place.dart';

const _place = 'test.session';
const _session = SessionPlace(_place, handlersKey: 'frames');

void fill(Map<String, Object?> data) => Places.register(_place, PlaceEntry(id: 'filler', data: data));

void main() {
  setUp(Places.clear);
  tearDown(Places.clear);

  test('nobody fills the place: everything is empty and nothing throws', () async {
    expect(_session.read<int>('x'), isNull);
    _session.call('leave');
    await _session.end('endSession');
    expect(_session.draw('overlay'), isA<SizedBox>());
    expect(_session.draw1<bool>('layers', true), isA<SizedBox>());
    expect(_session.draw2<String, double>('line', 'a', 1), isA<SizedBox>());
    _session.hooks().onExit();
    _session.hooks().cleanup();
    _session.deliver('showGifts', {});
  });

  test('it reads what the filler keeps and runs it', () async {
    final calls = <String>[];
    fill({
      'count': 3,
      'leave': () => calls.add('leave'),
      'endSession': () async => calls.add('end'),
      'overlay': () => const Text('o', textDirection: TextDirection.ltr),
      'layers': (bool live) => Text('live=$live', textDirection: TextDirection.ltr),
      'line': (String a, double b) => Text('$a$b', textDirection: TextDirection.ltr),
    });

    expect(_session.read<int>('count'), 3);
    _session.call('leave');
    await _session.end('endSession');
    expect(calls, ['leave', 'end']);
    expect((_session.draw('overlay') as Text).data, 'o');
    expect((_session.draw1<bool>('layers', true) as Text).data, 'live=true');
    expect((_session.draw2<String, double>('line', 'a', 1) as Text).data, 'a1.0');
  });

  test('hooks call the four keys: leave, minimize, closeScreen, tearDown', () {
    final calls = <String>[];
    fill({for (final k in ['leave', 'minimize', 'closeScreen', 'tearDown']) k: () => calls.add(k)});

    final h = _session.hooks();
    h.onExit();
    h.onMinimize();
    h.onScreenClosed();
    h.cleanup();

    expect(calls, ['leave', 'minimize', 'closeScreen', 'tearDown']);
  });

  test('deliver hands the data to the handler of its type; a missing type or map breaks nothing', () {
    final got = <String>[];
    _session.deliver('showGifts', {'a': 1});
    fill({
      'frames': <String, void Function(Map<String, dynamic>)>{'showGifts': (d) => got.add('${d['a']}')},
    });

    _session.deliver('showGifts', {'a': 1});
    _session.deliver('unknown', {'a': 2});

    expect(got, ['1']);
  });
}

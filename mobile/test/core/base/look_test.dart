import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:general/src/core/base/look.dart';

/// The base's part of the themes model: a feature registers the ways it can draw a page, the active theme chooses one per page,
/// and a page asks which. The base names no page and no look.
const String _page = 'demo.page';
const String _other = 'demo.other';

void main() {
  setUp(() {
    Look.reset();
    lookRegistry.clear();
    lookRegistry.register(const LookRegistration<String>(point: _page, look: 'grid', value: 'the grid'));
    lookRegistry.register(const LookRegistration<String>(point: _page, look: 'chips', value: 'the chips'));
    lookRegistry.register(const LookRegistration<int>(point: _other, look: 'grid', value: 7));
  });

  tearDown(() {
    Look.reset();
    lookRegistry.clear();
  });

  test('with nothing chosen every page draws its default (null)', () {
    expect(Look.of<String>(_page), isNull);
    expect(Look.idOf(_page), isNull);
  });

  test('a chosen look hands back what its owner registered, per point', () {
    Look.apply({_page: 'chips', _other: 'grid'});
    expect(Look.of<String>(_page), 'the chips');
    expect(Look.of<int>(_other), 7);
  });

  test('a look nobody registered, an unknown page and a wrong type all fall back to the default, never throw', () {
    Look.apply({_page: 'gone', 'demo.unknown': 'grid', _other: 'grid'});
    expect(Look.of<String>(_page), isNull, reason: 'the feature that had it is gone, or the app is older than the theme');
    expect(Look.of<String>('demo.unknown'), isNull);
    expect(Look.of<String>(_other), isNull, reason: 'the owner asked for another type than it registered');
  });

  test('the choice is replaced whole, and the same choice again does not notify', () {
    var notified = 0;
    void count() => notified++;
    Look.chosen.addListener(count);
    addTearDown(() => Look.chosen.removeListener(count));

    Look.apply({_page: 'grid'});
    Look.apply({_page: 'grid'});
    expect(notified, 1);

    Look.apply({_other: 'grid'});
    expect(Look.idOf(_page), isNull, reason: 'a point the new theme leaves out goes back to its default');
    expect(notified, 2);
  });

  test('the chosen map cannot be changed from outside: a change goes through apply', () {
    Look.apply({_page: 'grid'});
    expect(() => Look.chosen.value['x.y'] = 'z', throwsUnsupportedError);
    expect(Look.chosen.value, {_page: 'grid'});
  });

  test('a closed gate (the feature that owns the theme is off) draws every default', () {
    Look.apply({_page: 'grid'});
    Look.isOpen = () => false;
    expect(Look.of<String>(_page), isNull);
    Look.isOpen = () => true;
    expect(Look.of<String>(_page), 'the grid');
  });

  testWidgets('LookBuilder draws again when the active theme changes, and null means the default', (tester) async {
    await tester.pumpWidget(Directionality(
      textDirection: TextDirection.ltr,
      child: LookBuilder<String>(point: _page, builder: (_, look) => Text(look ?? 'default')),
    ));
    expect(find.text('default'), findsOneWidget);

    Look.apply({_page: 'chips'});
    await tester.pump();
    expect(find.text('the chips'), findsOneWidget);

    Look.apply(const {});
    await tester.pump();
    expect(find.text('default'), findsOneWidget);
  });

  testWidgets('asking the gate again with the same answer draws nothing again; a changed answer draws once', (tester) async {
    var builds = 0;
    await tester.pumpWidget(Directionality(
      textDirection: TextDirection.ltr,
      child: LookBuilder<String>(
        point: _page,
        builder: (_, look) {
          builds++;
          return Text(look ?? 'default');
        },
      ),
    ));
    Look.refreshGate(); // the first answer is only remembered
    await tester.pump();
    final settled = builds;

    for (var i = 0; i < 3; i++) {
      Look.refreshGate(); // the config answer arrives again: the switch table says the same
    }
    await tester.pump();
    expect(builds, settled, reason: 'the same gate again must not redraw every page');

    Look.isOpen = () => false;
    Look.refreshGate();
    Look.refreshGate();
    await tester.pump();
    expect(builds, settled + 1, reason: 'a changed gate redraws once, however many times it is asked after');
  });

  test('registering the same look twice (a module registered again) does not double it', () {
    lookRegistry.register(const LookRegistration<String>(point: _page, look: 'grid', value: 'the grid'));
    expect(lookRegistry.all.where((e) => e.point == _page && e.look == 'grid').length, 1);
  });

  group('what a look needs', () {
    setUp(() {
      lookRegistry.register(const LookRegistration<String>(point: 'demo.needy', look: 'social', value: 'x', requiresFeatures: ['alpha', 'beta']));
      lookRegistry.register(const LookRegistration<String>(point: 'demo.second', look: 'social', value: 'y', requiresFeatures: ['beta', 'gamma']));
    });

    test('a look says which features it needs, and one that says nothing needs none', () {
      expect(Look.requiresOf('social', point: 'demo.needy'), {'alpha', 'beta'});
      expect(Look.requiresOf('grid', point: _page), isEmpty);
    });

    test('without a point it is the union over every point that registered the look', () {
      expect(Look.requiresOf('social'), {'alpha', 'beta', 'gamma'});
    });

    test('a look nobody registered needs nothing, and the declaration does not change what a page draws', () {
      expect(Look.requiresOf('gone'), isEmpty);
      Look.apply({'demo.needy': 'social'});
      expect(Look.of<String>('demo.needy'), 'x');
    });
  });
}

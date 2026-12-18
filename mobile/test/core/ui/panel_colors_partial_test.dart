import 'dart:math' as math;

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import '../../support/panel_colors_fixture.dart';

/// An answer from the panel that carries colours opens the app, even when it lacks roles. The app names no colour of its own, so a
/// missing role takes the colour of the nearest role of the SAME answer (`PanelRoles.nearest`), and the log says so once. What stays
/// on the neutral screen is a phone with no answer at all, or an answer with nothing legible in it (no surface or no text colour).
/// The answer the phone kept is completed the same way (an update added a role): it opens the app too, tells no one, and says it was
/// short so the boot asks the panel for the real value.
///
/// Mutations that must turn this red: the first name of a list read as the last; the alpha of a layer dropped; the text-on-colour
/// pick made by name; an unresolved role painted with a literal; the table losing a role; the note sent twice or not at all; the same
/// role of the other look given up or put before the neighbours of the look's own; the flag of a short kept answer never raised,
/// raised by a panel answer, or dropped by a second restore.
void main() {
  final noteWas = PanelColors.noteTo;
  late List<String> notes;

  setUp(() {
    notes = [];
    PanelColors.noteTo = notes.add;
    PanelColors.resetForTest(); // the phone that holds nothing
  });
  tearDown(() => PanelColors.noteTo = noteWas);

  Map<String, dynamic> without(Iterable<String> roles, {Iterable<String> looks = const ['light', 'dark']}) {
    final answer = panelColorsFixture();
    for (final look in looks) {
      (answer[look] as Map).removeWhere((role, _) => roles.contains(role));
    }
    return answer;
  }

  Color hex(Object? value) => Methods.safeHexColor(value as String)!;
  int rgb(Color c) => c.toARGB32() & 0xFFFFFF;

  double contrast(Color a, Color b) {
    final la = a.computeLuminance();
    final lb = b.computeLuminance();
    return (math.max(la, lb) + 0.05) / (math.min(la, lb) + 0.05);
  }

  const six = ['primary', 'secondary', 'background', 'card', 'text', 'header'];

  group('the table of nearest roles', () {
    test('every role has a list, and every name in it is a role of the contract', () {
      final all = PanelRoles.all.toSet();
      expect(PanelRoles.nearest.keys.toSet(), all, reason: 'a role added to PanelRoles.all needs its list');
      PanelRoles.nearest.forEach((role, names) {
        expect(names, isNotEmpty, reason: role);
        expect(names.toSet().length, names.length, reason: '$role names a role twice');
        expect(names, isNot(contains(role)), reason: '$role cannot be its own nearest');
        expect(names.where((n) => !all.contains(n)), isEmpty, reason: '$role names something that is not a role');
      });
      for (final e in PanelRoles.drawnOn.entries) {
        expect(all, contains(e.key));
        expect(all, contains(e.value.$1));
        expect(e.value.$2.where((n) => !all.contains(n)), isEmpty, reason: '${e.key} picks among something that is not a role');
      }
      expect(PanelRoles.layerAlpha.keys.where((n) => !all.contains(n)), isEmpty);
    });

    test('no list holds a literal: a name is a role, never a colour', () {
      final names = [...PanelRoles.nearest.values.expand((l) => l), ...PanelRoles.drawnOn.values.expand((v) => v.$2)];
      expect(names.where((n) => n.startsWith('#') || n.startsWith('0x')), isEmpty);
    });
  });

  group('one role short', () {
    test('every role, taken out of the answer on its own, is filled from the nearest role the answer carries', () {
      final full = panelColorsFixture();
      for (final role in PanelRoles.all) {
        PanelColors.resetForTest();
        expect(PanelColors.install(without([role])), isTrue, reason: 'the answer short of $role must open the app');
        expect(PanelColors.isLoaded, isTrue);
        for (final (look, mode) in [('light', Brightness.light), ('dark', Brightness.dark)]) {
          final carried = full[look] as Map<String, dynamic>;
          final got = PanelColors.of(mode)[role];
          final over = PanelRoles.drawnOn[role];
          if (over != null) {
            final ground = hex(carried[over.$1]);
            final candidates = [for (final n in over.$2) hex(carried[n])];
            final best = candidates.map((c) => contrast(c, ground)).reduce(math.max);
            expect(candidates.map(rgb), contains(rgb(got)), reason: '$look.$role is one of the colours the answer carries');
            expect(contrast(got, ground), closeTo(best, 1e-9), reason: '$look.$role is the most legible of them on ${over.$1}');
          } else {
            final first = PanelRoles.nearest[role]!.first;
            var want = hex(carried[first]);
            final alpha = PanelRoles.layerAlpha[role];
            if (alpha != null && want.a >= 1) want = want.withAlpha(alpha);
            expect(got, want, reason: '$look.$role takes $first, the first of its list');
          }
        }
      }
    });

    test('a role short in ONE look is filled from that look, not from the other', () {
      expect(PanelColors.install(without(['field'], looks: ['dark'])), isTrue);
      final full = panelColorsFixture();
      expect(PanelColors.of(Brightness.dark).field, PanelColors.of(Brightness.dark).card);
      expect(PanelColors.of(Brightness.light).field, hex((full['light'] as Map)['field']));
      expect(PanelColors.of(Brightness.dark).card, hex((full['dark'] as Map)['card']), reason: 'the dark card is its own');
    });

    test('a value that is not a colour is a role short', () {
      final answer = panelColorsFixture();
      (answer['light'] as Map)['card'] = 'not-a-colour';
      (answer['light'] as Map)['border'] = 5;
      (answer['light'] as Map)['text'] = '#12';
      expect(PanelColors.install(answer), isTrue);
      final light = PanelColors.of(Brightness.light);
      final carried = panelColorsFixture()['light'] as Map<String, dynamic>;
      expect(light.card, hex(carried['surface_alt']), reason: 'the card takes its nearest');
      expect(light.text, hex(carried['icon']));
      expect(light.border, hex(carried['shimmer_base']));
    });

    test('the text drawn on a colour is the one that can be read on it, whatever the colour is', () {
      final darkBar = without(['on_header']);
      (darkBar['light'] as Map)['header'] = '#101820';
      expect(PanelColors.install(darkBar), isTrue);
      expect(PanelColors.of(Brightness.light).onHeader, hex((darkBar['light'] as Map)['card']), reason: 'a dark bar: the light colour');

      PanelColors.resetForTest();
      final paleBar = without(['on_header']);
      (paleBar['light'] as Map)['header'] = '#FFFFFF';
      expect(PanelColors.install(paleBar), isTrue);
      expect(PanelColors.of(Brightness.light).onHeader, hex((paleBar['light'] as Map)['text']), reason: 'a pale bar: the text colour');
    });

    test('a see-through layer made from a solid colour keeps the alpha the panel gives it', () {
      expect(PanelColors.install(without(['scrim', 'cover_glass'])), isTrue);
      final full = panelColorsFixture();
      for (final (look, mode) in [('light', Brightness.light), ('dark', Brightness.dark)]) {
        final bottom = hex((full[look] as Map)['backdrop_bottom']);
        expect(PanelColors.of(mode).scrim, bottom.withAlpha(0x66), reason: '$look scrim');
        expect(PanelColors.of(mode).coverGlass, bottom.withAlpha(0x59), reason: '$look cover_glass');
      }
    });

    test('what is in force wins over the table: a half-filled answer after the first keeps the old values', () {
      expect(PanelColors.install(panelColorsFixture()), isTrue);
      final before = PanelColors.of(Brightness.light);
      expect(PanelColors.install({'light': {'card': '#FAFAFA'}}), isTrue);
      expect(PanelColors.of(Brightness.light).field, before.field, reason: 'field is not pulled to the new card');
      expect(PanelColors.of(Brightness.light).card, const Color(0xFFFAFAFA));
      expect(notes, isEmpty);
    });
  });

  group('a sparse answer', () {
    test('the six colours the panel owns, in one look, fill both looks and every role with nothing but themselves', () {
      final full = panelColorsFixture();
      final answer = {
        'version': 'six',
        'light': {for (final role in six) role: (full['light'] as Map)[role]},
      };
      expect(PanelColors.install(answer), isTrue);
      expect(PanelColors.isLoaded, isTrue);

      final ownColours = {for (final role in six) rgb(hex((full['light'] as Map)[role]))};
      for (final mode in Brightness.values) {
        final palette = PanelColors.of(mode);
        for (final role in PanelRoles.all) {
          expect(ownColours, contains(rgb(palette[role])), reason: '$mode.$role is one of the six: the app added no colour');
        }
      }
      expect(PanelColors.of(Brightness.dark).toHex(), PanelColors.of(Brightness.light).toHex(), reason: 'the look it lacks is the other look');
      expect(PanelColors.version, 'six');
    });

    test('a look that is all the answer has is used in the other look too, in either direction', () {
      final full = panelColorsFixture();
      for (final (given, other) in [('dark', Brightness.light), ('light', Brightness.dark)]) {
        PanelColors.resetForTest();
        expect(PanelColors.install({given: full[given]}), isTrue, reason: 'only the $given look');
        expect(PanelColors.of(other).toHex(), PanelColors.of(given == 'dark' ? Brightness.dark : Brightness.light).toHex());
      }
    });

    test('one surface and one text colour are enough, and they are all the app paints with', () {
      final answer = {
        'light': {'background': '#F4F1EA', 'text': '#1B1A17'},
      };
      expect(PanelColors.install(answer), isTrue);
      final ours = {rgb(hex('#F4F1EA')), rgb(hex('#1B1A17'))};
      for (final role in PanelRoles.all) {
        expect(ours, contains(rgb(PanelColors.of(Brightness.light)[role])), reason: role);
      }
      final p = PanelColors.of(Brightness.light);
      expect(contrast(p.onPrimary, p.primary), greaterThan(4.5), reason: 'the text on the brand colour can be read');
    });

    test('any one surface with any one text colour is enough, whichever they are', () {
      const surfaces = ['background', 'background_alt', 'background_end', 'card', 'surface_alt', 'field', 'nav_background', 'header', 'header_band'];
      const texts = ['text', 'text_secondary', 'icon'];
      final full = panelColorsFixture();
      for (final surface in surfaces) {
        for (final text in texts) {
          PanelColors.resetForTest();
          final light = full['light'] as Map<String, dynamic>;
          expect(PanelColors.install({'light': {surface: light[surface], text: light[text]}}), isTrue, reason: '$surface with $text');
          final ours = {rgb(hex(light[surface])), rgb(hex(light[text]))};
          for (final role in PanelRoles.all) {
            expect(ours, contains(rgb(PanelColors.of(Brightness.light)[role])), reason: '$role, from $surface and $text only');
          }
        }
      }
    });

    test('an answer with no surface or no text colour applies nothing: there is nothing legible to fill the rest from', () {
      final full = panelColorsFixture();
      Map<String, dynamic> only(List<String> roles) => {
            'light': {for (final r in roles) r: (full['light'] as Map)[r]},
            'dark': {for (final r in roles) r: (full['dark'] as Map)[r]},
          };
      for (final answer in <Object?>[
        only(['primary', 'secondary', 'gold']),
        only(['background', 'card', 'header']),
        only(['text', 'icon']),
        {'light': {'background': '#12', 'text': 7}},
        {'light': <String, dynamic>{}, 'dark': <String, dynamic>{}},
        {'light': 'x', 'dark': 3},
        <String, dynamic>{},
        'x',
        null,
      ]) {
        PanelColors.resetForTest();
        expect(PanelColors.install(answer), isFalse, reason: '$answer');
        expect(PanelColors.isLoaded, isFalse, reason: '$answer');
      }
      expect(notes, isEmpty);
    });
  });

  group('a role none of whose neighbours the look carries', () {
    // The light look carries a surface and a text colour and nothing else, so `gold` and `danger` have no neighbour in it (their
    // lists name the other golds, the other reds, the brand colour: none of them there yet). The dark look carries every role.
    Map<String, dynamic> lightOnlyBackgroundAndText() {
      final full = panelColorsFixture();
      final light = full['light'] as Map<String, dynamic>;
      final dark = (full['dark'] as Map<String, dynamic>)
        ..['gold'] = '#123456'
        ..['danger'] = '#654321';
      return {
        'light': {'background': light['background'], 'text': light['text']},
        'dark': dark,
      };
    }

    test('takes the same role of the other look, which carries it', () {
      expect(PanelColors.install(lightOnlyBackgroundAndText()), isTrue);
      final light = PanelColors.of(Brightness.light);
      expect(light.gold, hex('#123456'), reason: 'no gold-like role in the light look: the dark look\'s gold');
      expect(light.danger, hex('#654321'));
      expect(PanelColors.of(Brightness.dark).gold, hex('#123456'), reason: 'the dark look is its own');
    });

    test('but a neighbour in the look\'s own colours comes first: the other look is the last resort', () {
      final answer = lightOnlyBackgroundAndText();
      expect(PanelColors.install(answer), isTrue);
      final light = PanelColors.of(Brightness.light);
      final carried = answer['light'] as Map<String, dynamic>;
      expect(light.card, hex(carried['background']), reason: 'the card has the background among its neighbours: not the dark card');
      expect(light.card, isNot(PanelColors.of(Brightness.dark).card));
    });
  });

  group('the answer the phone kept', () {
    test('one the app has outgrown is completed like any other: it opens the app, says it was short, and tells no one', () {
      final short = without(['primary_edge']);
      expect(PanelColors.install(short, kept: true), isTrue);
      expect(PanelColors.isLoaded, isTrue);
      expect(PanelColors.keptAnswerWasShort, isTrue);
      final light = PanelColors.of(Brightness.light);
      expect(light.primaryEdge, light.primary, reason: 'the role takes its nearest');
      expect(notes, isEmpty, reason: 'an update added the role; the panel is not at fault');
    });

    test('a short answer from the panel is not a short kept answer: the flag stays down', () {
      expect(PanelColors.install(without(['primary_edge'])), isTrue);
      expect(PanelColors.keptAnswerWasShort, isFalse);
    });

    test('a complete one leaves the flag down', () {
      expect(PanelColors.install(panelColorsFixture(), kept: true), isTrue);
      expect(PanelColors.keptAnswerWasShort, isFalse);
    });

    test('restoring it again (the splash does) keeps the flag up and tells no one', () {
      final short = without(['primary_edge']);
      expect(PanelColors.install(short, kept: true), isTrue);
      expect(PanelColors.install(short, kept: true), isFalse);
      expect(PanelColors.keptAnswerWasShort, isTrue, reason: 'the colours in force are still the completed ones');
      expect(notes, isEmpty);
    });

    test('one with nothing legible in it applies nothing and leaves the flag down', () {
      expect(PanelColors.install({'light': {'primary': '#112233'}, 'dark': {'primary': '#112233'}}, kept: true), isFalse);
      expect(PanelColors.isLoaded, isFalse);
      expect(PanelColors.keptAnswerWasShort, isFalse);
    });

    test('the panel answering afterwards replaces the value that was filled in, and tells no one either', () {
      PanelColors.install(without(['primary_edge']), kept: true);

      final live = panelColorsFixture();
      (live['light'] as Map)['primary_edge'] = '#112233';
      expect(PanelColors.install(live), isTrue);

      expect(PanelColors.of(Brightness.light).primaryEdge, hex('#112233'), reason: 'a role in the answer is the panel\'s, whatever filled it before');
      expect(notes, isEmpty, reason: 'nothing of the live answer was filled in');
    });
  });

  group('the note', () {
    test('one note, naming the roles and the looks, when roles were filled; none for a complete answer', () {
      expect(PanelColors.install(panelColorsFixture()), isTrue);
      expect(notes, isEmpty);

      PanelColors.resetForTest();
      final short = without(['primary_edge', 'scrim'], looks: ['light'])..['dark'] = without(['field'])['dark'];
      expect(PanelColors.install(short), isTrue);
      expect(notes.length, 1);
      expect(notes.single, allOf(contains('light: scrim, primary_edge'), contains('dark: field'), contains('PanelRoles.nearest')));
    });

    test('the same answer again, and the next answers, say nothing more: what is in force keeps its values', () {
      final short = without(['primary_edge']);
      expect(PanelColors.install(short), isTrue);
      expect(PanelColors.install(short), isFalse);
      expect(PanelColors.install(short..['version'] = '2'), isFalse);
      expect(PanelColors.install({'light': {'primary': '#112233'}}), isTrue);
      expect(notes.length, 1);
    });

    test('a look the answer lacks is told as a whole', () {
      final full = panelColorsFixture();
      expect(PanelColors.install({'light': full['light']}), isTrue);
      expect(notes.single, contains('dark: all ${PanelRoles.all.length} roles'));
    });
  });
}

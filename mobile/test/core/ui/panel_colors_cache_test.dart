import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/model/colors_model.dart';

import '../../support/panel_colors_fixture.dart';

/// What the phone keeps of the panel answer, and what it asks the server: the answer survives a cold start, the
/// model reads the `palette` key of the response.
void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_panel_cache');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.openBox(KeysManager.Last_Time_Cache_Box);
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  final noteWas = PanelColors.noteTo;
  late List<String> notes;

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
    await Hive.box(KeysManager.Last_Time_Cache_Box).clear();
    notes = [];
    PanelColors.noteTo = notes.add;
  });

  tearDown(() => PanelColors.noteTo = noteWas);

  Map<String, dynamic> answer(String hex, {String version = 'v7'}) => {
        'version': version,
        'light': {'primary': hex},
        'dark': {'primary': hex},
      };

  group('the response key', () {
    test('ColorsModel reads the palette block under `palette`', () {
      final model = ColorsModel.fromJson({'palette': answer('#C81E5A')});
      expect(model.palette, isNotNull);
      expect((model.palette!['light'] as Map)['primary'], '#C81E5A');
    });

    test('a response without `palette` leaves it null', () {
      expect(ColorsModel.fromJson({'palettes': answer('#C81E5A')}).palette, isNull);
      expect(ColorsModel.fromJson(const <String, dynamic>{}).palette, isNull);
    });
  });

  group('the answer kept on the phone', () {
    test('persist then restoreCached after a restart brings the answer back', () async {
      PanelColors.install(answer('#C81E5A'));
      await PanelColors.persist();

      // The cold start: nothing in force (the app carries no colour), then the cache.
      PanelColors.resetForTest();
      expect(PanelColors.isLoaded, isFalse);
      PanelColors.restoreCached();

      expect(PanelColors.isLoaded, isTrue);
      expect(PanelColors.of(Brightness.dark).primary, const Color(0xFFC81E5A));
      expect(PanelColors.of(Brightness.light).primary, const Color(0xFFC81E5A));
      expect(PanelColors.version, 'v7');
    });

    test('a corrupt cache applies nothing: no colour is in force and the boot has to ask', () async {
      PanelColors.resetForTest();
      for (final damaged in ['{not json', '[]', '"text"', '{"light": 3, "dark": 4}']) {
        await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY, damaged);
        PanelColors.restoreCached();
        expect(PanelColors.isLoaded, isFalse, reason: 'cache: $damaged');
      }
    });

    test('a cache that lacks a role the app knows (an update added it) is completed from its nearest role, in either look, and says it was short', () async {
      for (final (look, mode) in [('light', Brightness.light), ('dark', Brightness.dark)]) {
        final kept = _fixture();
        (kept[look] as Map).remove('primary_edge');
        (kept[look] as Map)['primary'] = '#112233';
        await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY, jsonEncode(kept));
        PanelColors.resetForTest();
        PanelColors.restoreCached();

        expect(PanelColors.isLoaded, isTrue, reason: 'one role short in the $look look');
        expect(PanelColors.keptAnswerWasShort, isTrue, reason: look);
        expect(PanelColors.of(mode).primaryEdge, const Color(0xFF112233), reason: 'the $look edge takes the $look brand colour');
        expect(PanelColors.of(mode).primary, const Color(0xFF112233), reason: 'what the cache carried is kept as it was');
        expect(notes, isEmpty, reason: 'an update added the role; the panel is not at fault');
        final fixture = _fixture();
        final otherMode = mode == Brightness.light ? Brightness.dark : Brightness.light;
        final otherLook = look == 'light' ? 'dark' : 'light';
        expect(PanelColors.of(otherMode).primaryEdge, Methods.safeHexColor((fixture[otherLook] as Map)['primary_edge'] as String), reason: 'the other look is whole');
      }
    });

    test('a cache that holds nothing legible (the brand colour only) applies nothing, and is not short either', () async {
      await HiveManager().saveData(
        KeysManager.USER_BOX,
        KeysManager.PANEL_PALETTE_KEY,
        jsonEncode({'version': 'x', 'light': {'primary': '#112233'}, 'dark': {'primary': '#112233'}}),
      );
      PanelColors.resetForTest();
      PanelColors.restoreCached();
      expect(PanelColors.isLoaded, isFalse);
      expect(PanelColors.keptAnswerWasShort, isFalse);
    });

    test('the panel\'s answer replaces a short kept answer with a whole one, even when it sends exactly what was filled in', () async {
      // The fixture's primary_edge is its primary: the answer below changes nothing in force, and must still be kept.
      final kept = _fixture();
      (kept['light'] as Map).remove('primary_edge');
      await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY, jsonEncode(kept));
      PanelColors.resetForTest();
      PanelColors.restoreCached();
      expect(PanelColors.keptAnswerWasShort, isTrue);

      await PanelColors.apply(_fixture());

      expect(PanelColors.keptAnswerWasShort, isFalse, reason: 'the kept answer is whole now');
      final stored = jsonDecode(HiveManager().getData<String>(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY)!) as Map<String, dynamic>;
      expect((stored['light'] as Map), contains('primary_edge'), reason: 'the next start finds no role short, and does not ask again');
      PanelColors.resetForTest();
      PanelColors.restoreCached();
      expect(PanelColors.isLoaded, isTrue);
      expect(PanelColors.keptAnswerWasShort, isFalse);
    });

    test('a whole cache is not short', () async {
      PanelColors.install(_fixture());
      await PanelColors.persist();
      PanelColors.resetForTest();
      PanelColors.restoreCached();
      expect(PanelColors.isLoaded, isTrue);
      expect(PanelColors.keptAnswerWasShort, isFalse);
    });

    test('the answer the app kept (the shape persist writes) is read back by the next start', () async {
      final answer = _fixture()..['version'] = 'v8';
      PanelColors.resetForTest();
      PanelColors.install(answer);
      await PanelColors.persist();
      final before = PanelColors.of(Brightness.light).toHex();
      PanelColors.resetForTest();
      PanelColors.restoreCached();
      expect(PanelColors.of(Brightness.light).toHex(), before);
      expect(PanelColors.version, 'v8');
    });

    test('apply keeps the answer when it changed the colours', () async {
      expect(PanelColors.hasCachedAnswer, isFalse);
      await PanelColors.apply(answer('#C81E5A'));
      expect(PanelColors.hasCachedAnswer, isTrue);
    });

    test('apply also keeps an answer equal to the one in force when the phone holds none', () async {
      await PanelColors.apply(_fixture());
      expect(PanelColors.hasCachedAnswer, isTrue);
    });

    test('the first answer after a damaged cache replaces it', () async {
      await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY, '{not json');
      PanelColors.resetForTest();
      PanelColors.restoreCached();
      expect(PanelColors.isLoaded, isFalse);

      await PanelColors.apply(_fixture()..['version'] = 'v9');
      PanelColors.resetForTest();
      PanelColors.restoreCached();
      expect(PanelColors.isLoaded, isTrue, reason: 'what is on the phone now reads back');
      expect(PanelColors.version, 'v9');
    });

    test('apply with no palette in the response keeps nothing', () async {
      await PanelColors.apply(null);
      expect(PanelColors.hasCachedAnswer, isFalse);
    });
  });
}

Map<String, dynamic> _fixture() => panelColorsFixture();

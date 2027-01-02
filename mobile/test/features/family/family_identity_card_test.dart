import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart' show Hive, KeysManager;
import 'package:general/src/core/ui/app_tokens.dart';
import 'package:general/src/core/widgets/identity/identity_blocks.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';
import 'package:general/src/core/widgets/user_image.dart';
import 'package:general/src/features/family/family_identity_card.dart';
import 'package:general/src/features/family/family_module.dart';
import 'package:general/src/features/family/family_slots.dart';
import 'package:get_it/get_it.dart';
import '../../support/settle_cache_spaces.dart';

/// The family's card in the small profile sheet: the family's square rounded picture and name, with the background of the
/// family's level under them. It comes from the sheet's one answer (`family_data`), shows for anyone who opens a member's profile (it is the profile owner's answer) and not for a user with no family.
void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_family_identity_card_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await settleCacheSpaces();
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  setUp(() {
    identityCards.clear();
    profileMenuEntries.clear();
    userProfileSections.clear();
    Places.clear();
    AppFeatures.reset();
    FamilyModule().registerDependencies(GetIt.asNewInstance());
  });

  tearDown(() {
    identityCards.clear();
    profileMenuEntries.clear();
    userProfileSections.clear();
    Places.clear();
    AppFeatures.reset();
  });

  const sheetSize = IdentityCardSize(height: 104, title: false);

  IdentitySubject subject(Map<String, Object?> extras) => IdentitySubject(userId: '5', extras: UserExtras(extras));

  Future<void> pump(WidgetTester tester, IdentitySubject s, {IdentityCardSize size = sheetSize, double width = 390, TextDirection direction = TextDirection.ltr, double textScale = 1}) {
    tester.view.physicalSize = Size(width, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    return tester.pumpWidget(
      ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) => MaterialApp(
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)),
            child: Directionality(textDirection: direction, child: child!),
          ),
          home: Scaffold(body: IdentityCard(subject: s, size: size)),
        ),
      ),
    );
  }

  Map<String, Object?> family({String bg = '', String levelName = 'Gold'}) => {
        'family_data': {
          'id': 4,
          'family_name': 'Lions',
          'owner_id': 9,
          'img': '',
          'num_of_members': 7,
          'level': {'level_name': levelName, 'level_bg': bg},
        },
      };

  test('the module puts the card in the identity cards place under the families switch', () {
    expect(identityCards.visible().map((e) => e.id), contains('family'));
    expect(familyIdentityCard.feature, 'families');
    AppFeatures.applyFromJson({'families': {'enabled': false}});
    expect(identityCards.visible().map((e) => e.id), isNot(contains('family')));
  });

  test('the brief reads the level name and its background from the payload', () {
    final brief = FamilyBrief.fromPayload({
      'id': 4, 'family_name': 'Lions', 'level': {'level_name': 'Gold', 'level_bg': 'levels/purple.png'},
    })!;
    expect([brief.levelName, brief.levelBackground], ['Gold', 'levels/purple.png']);
    final plain = FamilyBrief.fromPayload({'id': 4, 'family_name': 'Lions'})!;
    expect([plain.levelName, plain.levelBackground], ['', '']);
  });

  testWidgets('a member sees the family: a rounded square picture, the name, the members and the level', (tester) async {
    await pump(tester, subject(family()));

    expect(find.byKey(const ValueKey('family_identity_card')), findsOneWidget);
    expect(find.text('Lions'), findsOneWidget);
    expect(find.text('7'), findsOneWidget);
    expect(find.text('Gold'), findsOneWidget);
    expect(tester.widget<EntityImage>(find.byKey(const ValueKey('family_square_face'))).size, greaterThan(0), reason: 'the family picture is an EntityImage: a rounded square, never a circle (the shape is the widgets own)');
    expect(tester.getSize(find.byKey(const ValueKey('family_square_face'))).width, tester.getSize(find.byKey(const ValueKey('family_square_face'))).height);
  });

  testWidgets('the level background is drawn under the card when the level has one, a plain fill when not', (tester) async {
    await pump(tester, subject(family(bg: 'levels/purple.png')));
    expect(find.byKey(const ValueKey('family_level_bg')), findsOneWidget);
    expect(find.byKey(const ValueKey('family_level_bg_empty')), findsNothing);

    await pump(tester, subject(family()));
    expect(find.byKey(const ValueKey('family_level_bg')), findsNothing);
    expect(find.byKey(const ValueKey('family_level_bg_empty')), findsOneWidget);
  });

  testWidgets('someone with no family (or with the switch closed) gets no card and no gap', (tester) async {
    await pump(tester, subject(const {}));
    expect(find.byKey(const ValueKey('family_identity_card')), findsNothing);
    expect(tester.getSize(find.byType(IdentityCard)).height, 0);

    await pump(tester, subject(const {'family_data': null}));
    expect(find.byKey(const ValueKey('family_identity_card')), findsNothing);

    AppFeatures.applyFromJson({'families': {'enabled': false}});
    await pump(tester, subject(family()));
    expect(find.byKey(const ValueKey('family_identity_card')), findsNothing);
  });

  testWidgets('a family answer missing its name or its id (or with an id of 0) draws no card', (tester) async {
    Map<String, Object?> data(Map<String, Object?> over) => {
          'family_data': {'id': 4, 'family_name': 'Lions', 'img': '', 'num_of_members': 7, ...over},
        };

    await pump(tester, subject(data(const {})));
    expect(find.byKey(const ValueKey('family_identity_card')), findsOneWidget, reason: 'the complete answer does draw it');

    for (final broken in [
      data({'family_name': null}),
      data({'family_name': ''}),
      data({'id': null}),
      data({'id': 0}),
    ]) {
      await pump(tester, subject(broken));
      expect(find.byKey(const ValueKey('family_identity_card')), findsNothing, reason: '$broken');
    }
  });

  testWidgets('a narrow screen, right-to-left and a 2x font: nothing overflows, in width or in height', (tester) async {
    final long = family(levelName: 'A very long level name that cannot fit') ;
    (long['family_data']! as Map<String, Object?>)['family_name'] = 'A family name that is much too long for the narrow card';
    (long['family_data']! as Map<String, Object?>)['num_of_members'] = 1234567890123;

    await pump(tester, subject(long), width: 200, direction: TextDirection.rtl, textScale: 2);

    expect(tester.takeException(), isNull, reason: 'no RenderFlex overflow');
    expect(find.byKey(const ValueKey('family_identity_card')), findsOneWidget);
    expect(tester.getSize(find.byKey(const ValueKey('family_identity_card'))).height, lessThanOrEqualTo(104.h + AppSpace.lg.h));
  });

  testWidgets('the sheet draws no heading; a page that asks for one gets it', (tester) async {
    await pump(tester, subject(family()));
    expect(find.text('Family'), findsNothing);

    await pump(tester, subject(family()), size: const IdentityCardSize(height: 104));
    expect(find.text('Family'), findsOneWidget);
  });
}

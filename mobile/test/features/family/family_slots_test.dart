import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart' show Hive, KeysManager;
import 'package:general/src/features/family/family_module.dart';
import 'package:general/src/features/family/family_routes.dart';
import 'package:general/src/features/family/family_slots.dart';
import 'package:get_it/get_it.dart';
import '../../support/settle_cache_spaces.dart';

/// The family reaches the profile menu and someone's profile only through slots: closing the
/// app switch `families` (or removing the feature) leaves no row, no card and no route.
void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_family_slots_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await settleCacheSpaces();
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  setUp(() {
    profileMenuEntries.clear();
    userProfileSections.clear();
    Places.clear();
    AppFeatures.reset();
    FamilyModule().registerDependencies(GetIt.asNewInstance());
  });

  tearDown(() {
    profileMenuEntries.clear();
    userProfileSections.clear();
    Places.clear();
    AppFeatures.reset();
  });

  Future<void> pump(WidgetTester tester, Widget child) => tester.pumpWidget(
        ScreenUtilInit(
          designSize: const Size(390, 844),
          builder: (_, __) => MaterialApp(home: Scaffold(body: child)),
        ),
      );

  test('the module registers the menu row and the profile card under the families switch', () {
    expect(profileMenuEntries.visible().map((e) => e.id), contains(familyMenuEntryId));
    expect(userProfileSections.visible().map((e) => e.id), contains('family'));
    expect(familyMenuEntry.feature, 'families');
  });

  test('the row sits where each skin drew it: first in header art and asri, after the charge agency in the classic card', () {
    expect(familyMenuEntry.spotIn(const ProfileMenuSkin('header_art')), ProfileMenuSpot.first);
    expect(familyMenuEntry.spotIn(const ProfileMenuSkin('grid')), ProfileMenuSpot.first);
    expect(familyMenuEntry.spotIn(const ProfileMenuSkin('classic')), const ProfileMenuSpot.after('charge_agency'));
    expect(familyMenuEntry.hasDot, isTrue);
    // after the invitation row (order 5) in header art
    expect(familyMenuEntry.order, greaterThan(5));
  });

  test('closing the switch hides every family place', () {
    AppFeatures.applyFromJson({'families': {'enabled': false}});
    expect(profileMenuEntries.visible().map((e) => e.id), isNot(contains('family')));
    expect(userProfileSections.visible().map((e) => e.id), isNot(contains('family')));
    expect(FamilyModule().generateRoute(const RouteSettings(name: FamilyRoutes.familyRankPage)), isNull);
  });

  testWidgets('the families ranking place opens the ranking page of the family; closing the switch hides it', (tester) async {
    final pushed = <String?>[];
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(390, 844),
      builder: (_, __) => MaterialApp(
        onGenerateRoute: (settings) {
          pushed.add(settings.name);
          return MaterialPageRoute<void>(builder: (_) => const SizedBox(), settings: settings);
        },
        home: Builder(builder: (context) => TextButton(onPressed: () => Places.call('family.ranking', {'context': context}), child: const Text('go'))),
      ),
    ));
    expect(Places.entries('family.ranking'), isNotEmpty);
    await tester.tap(find.text('go'));
    await tester.pump();
    expect(pushed, contains(FamilyRoutes.familyRankPage));

    AppFeatures.applyFromJson({'families': {'enabled': false}});
    expect(Places.entries('family.ranking'), isEmpty, reason: 'the feature closed: no place, so no card to it');
  });

  test('the route names are the strings the app always used', () {
    expect(FamilyRoutes.familyScreen, '/family_screen');
    expect(FamilyRoutes.familyRankPage, '/family_rank_screen');
    expect(FamilyRoutes.deleteScreen, '/deleteScreen');
  });

  test('the payload brief reads the keys the server sends and nothing else', () {
    final brief = FamilyBrief.fromPayload({
      'id': 4, 'family_name': 'Lions', 'img': 'a.png', 'num_of_members': 7, 'owner_id': 9,
    })!;
    expect([brief.id, brief.name, brief.image, brief.memberCount, brief.ownerId], [4, 'Lions', 'a.png', 7, 9]);
    expect(FamilyBrief.fromPayload(null), isNull);
    expect(FamilyBrief.fromPayload('nope'), isNull);
  });

  testWidgets('the profile card shows the family only when the payload carries one', (tester) async {
    await pump(
      tester,
      Builder(
        builder: (c) => familyProfileSection.build(
          c,
          const UserProfileSubject(id: '1', data: {'family_id': 4, 'family_data': {'id': 4, 'family_name': 'Lions', 'owner_id': 9}}),
        ),
      ),
    );
    expect(find.text('Lions'), findsOneWidget);

    await pump(
      tester,
      Builder(
        builder: (c) => familyProfileSection.build(c, const UserProfileSubject(id: '1')),
      ),
    );
    expect(find.text('Lions'), findsNothing);
  });
}

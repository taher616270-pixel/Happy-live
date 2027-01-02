import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/family/family_module.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/features/family/family_routes.dart';

/// The four family pushes are opened by the family feature's own routes, not
/// by the base's switch; the owner's slug gates them.
void main() {
  final seen = <RouteSettings>[];

  setUp(() {
    seen.clear();
    notificationRoutes.clear();
    AppFeatures.reset();
    FamilyModule().registerDependencies(GetIt.asNewInstance());
  });

  tearDown(() {
    notificationRoutes.clear();
    AppFeatures.reset();
  });

  Future<NavigatorState> pumpNav(WidgetTester tester) async {
    final key = GlobalKey<NavigatorState>();
    await tester.pumpWidget(MaterialApp(
      navigatorKey: key,
      onGenerateRoute: (s) {
        seen.add(s);
        return MaterialPageRoute(
            settings: s, builder: (_) => const SizedBox());
      },
    ));
    return key.currentState!;
  }

  testWidgets('each family push type opens its screen with the family id',
      (tester) async {
    final nav = await pumpNav(tester);
    seen.clear();
    final expected = {
      'family': FamilyRoutes.familyScreen,
      'request-join-family': FamilyRoutes.familyRequests,
      'accept-user-family': FamilyRoutes.familyScreen,
      'family-level-upgrade': FamilyRoutes.familyScreen,
    };
    for (final e in expected.entries) {
      notificationRouteFor(e.key)!.open(nav, {'family_id': '42'});
      await tester.pump();
      expect(seen.last.name, e.value, reason: e.key);
      expect(seen.last.arguments, '42', reason: e.key);
    }
  });

  testWidgets('a push without family_id lands on the family list, no crash',
      (tester) async {
    final nav = await pumpNav(tester);
    seen.clear();
    for (final type in ['family', 'request-join-family']) {
      notificationRouteFor(type)!.open(nav, {'type': type});
      await tester.pump();
      expect(seen.last.name, FamilyRoutes.familyRankPage, reason: type);
    }
  });

  test('closing the families feature removes the four routes', () {
    AppFeatures.applyFromJson({
      'families': {'enabled': false},
    });
    for (final t in [
      'family',
      'request-join-family',
      'accept-user-family',
      'family-level-upgrade'
    ]) {
      expect(notificationRouteFor(t), isNull, reason: t);
    }
  });
}

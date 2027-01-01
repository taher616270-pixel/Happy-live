import 'package:flutter/material.dart';
import 'package:general/src/features/vip/vip_routes.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/features/vip/vip_module.dart';
import 'package:get_it/get_it.dart';

/// A tapped 'vips' push is opened by the VIP feature's own route; its slug
/// gates it.
void main() {
  final seen = <RouteSettings>[];

  setUp(() {
    seen.clear();
    notificationRoutes.clear();
    AppFeatures.reset();
    VipModule().registerDependencies(GetIt.asNewInstance());
  });

  tearDown(() {
    notificationRoutes.clear();
    AppFeatures.reset();
  });

  testWidgets('the vips push opens the VIP screen', (tester) async {
    final key = GlobalKey<NavigatorState>();
    await tester.pumpWidget(MaterialApp(
      navigatorKey: key,
      onGenerateRoute: (s) {
        seen.add(s);
        return MaterialPageRoute(
            settings: s, builder: (_) => const SizedBox());
      },
    ));
    seen.clear();
    notificationRouteFor('vips')!.open(key.currentState!, {});
    await tester.pump();
    expect(seen.last.name, VipRoutes.vipScreen);
  });

  test('closing the VIP feature removes the route', () {
    expect(notificationRouteFor('vips'), isNotNull);
    AppFeatures.applyFromJson({
      'vip': {'enabled': false},
    });
    expect(notificationRouteFor('vips'), isNull);
  });
}

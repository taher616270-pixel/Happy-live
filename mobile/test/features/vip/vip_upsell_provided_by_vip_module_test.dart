import 'package:general/src/features/vip/vip_parameters.dart';
import 'package:general/src/features/vip/vip_routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/vip/vip_upsell.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/features/vip/presentation/bloc/vip_center/vip_center_bloc.dart';
import 'package:general/src/features/vip/vip_module.dart';
import 'package:get_it/get_it.dart';

class _SpyBloc implements VipCenterBloc {
  final events = <Object>[];
  @override
  void add(event) => events.add(event);
  @override
  dynamic noSuchMethod(Invocation i) => super.noSuchMethod(i);
}

/// The privacy screen sends a viewer short of VIP to the VIP page through the
/// core VipUpsell port; the VIP feature is the one that provides it.
void main() {
  late _SpyBloc bloc;

  setUp(() {
    VipUpsell.clear();
    bloc = _SpyBloc();
    final di = GetIt.asNewInstance()..allowReassignment = true;
    VipModule().registerDependencies(di);
    di.registerSingleton<VipCenterBloc>(bloc);
  });

  tearDown(VipUpsell.clear);

  Future<BuildContext> pump(WidgetTester tester, List<RouteSettings> pushed) async {
    late BuildContext ctx;
    await tester.pumpWidget(MaterialApp(
      onGenerateRoute: (s) {
        if (s.name == VipRoutes.storeScreen) pushed.add(s);
        return MaterialPageRoute(settings: s, builder: (c) {
          if (s.name != VipRoutes.storeScreen) ctx = c;
          return const SizedBox();
        });
      },
    ));
    return ctx;
  }

  testWidgets('VipModule provides the opener, which resolves the bloc lazily', (tester) async {
    expect(VipUpsell.available, isTrue);
    final pushed = <RouteSettings>[];
    final ctx = await pump(tester, pushed);

    VipUpsell.open(ctx, level: 3);
    await tester.pump();

    expect(pushed.single.arguments, const NavigateVipParameter(vip: 3), reason: 'the store opens on the tab of the level asked for');
    expect(bloc.events, isEmpty, reason: 'the store reads the levels itself; the opener sends the bloc nothing');
  });

  testWidgets('an unknown level opens the store with no level asked for (its own first tab)', (tester) async {
    final pushed = <RouteSettings>[];
    final ctx = await pump(tester, pushed);

    VipUpsell.open(ctx);
    await tester.pump();

    expect(pushed.single.arguments, const NavigateVipParameter());
  });
}

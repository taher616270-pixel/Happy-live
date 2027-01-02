import 'package:general/src/features/agency/agency_strings.dart';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/api.dart';
import 'package:general/src/features/targets/targets_module.dart';
import 'package:general/src/features/targets/view/unit_target_stats_card.dart';
import '../../support/settle_cache_spaces.dart';

/// The unit target card is the `targets` add-on of the agencies: the host center draws it through the agency's target-card place.
/// Without the add-on a server that runs the unit system still gets the tier card (the agency does not name the unit card), and with it
/// the card appears. One file, one process: the place is global, so the order is the test.
void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_targets_module_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await settleCacheSpaces();
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  Map<String, dynamic> unitReport() => {
        'user_salary': {'cut_amount': 0, 'salary': 894.0},
        'request_leave_agency': null,
        'host_can_leave_agency': true,
        'diamonds': '127.5M',
        'live_minutes': '10:00:00',
        'target_system': 'unit',
        'unit_target': {
          'unit_diamonds': 6667,
          'host_amount_per_unit': '1.0000',
          'stats': {
            'today': {'diamonds': 25400, 'units': 2, 'dollars': '2.0000'},
            'week': {'diamonds': 5964575, 'units': 894, 'dollars': '894.0000'},
            'month': {'diamonds': 5964575, 'units': 894, 'dollars': '1049.5000'},
          },
        },
      };

  Widget host(Widget child) => ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) => MaterialApp(home: Scaffold(body: SingleChildScrollView(child: child))),
      );

  AgencyHostReportState stateOf() => AgencyHostReportState(
        requestState: RequestState.loaded,
        data: AgencyHostReportModel.fromJson(unitReport()),
      );

  testWidgets('without the add-on a unit server still draws the tier card', (tester) async {
    expect(agencyHostTargetCardSlot.visible(), isEmpty);

    await tester.pumpWidget(host(HostCenterTargetCard(state: stateOf())));
    await tester.pump();

    expect(find.byType(UnitTargetStatsCard), findsNothing);
    expect(find.text(AgencyStrings.achievedTarget), findsOneWidget);
  });

  testWidgets('with the add-on the unit card replaces it', (tester) async {
    TargetsModule().registerDependencies(GetIt.instance);

    await tester.pumpWidget(host(HostCenterTargetCard(state: stateOf())));
    await tester.pump();

    expect(find.byType(UnitTargetStatsCard), findsOneWidget);
    expect(find.text(AgencyStrings.achievedTarget), findsNothing);
  });
}

import 'package:general/src/features/targets/targets_strings.dart';
import 'package:general/src/features/agency/agency_strings.dart';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/agency_member_screen/components/monthly_data.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/target_window_countdown_card.dart';
import 'package:general/src/features/targets/data/unit_target_stats_model.dart';
import 'package:general/src/features/targets/targets_module.dart';
import 'package:general/src/features/targets/view/unit_target_stats_card.dart';
import '../../support/settle_cache_spaces.dart';

/// THE HOST CENTER UNDER THE UNIT TARGET SYSTEM.
///
/// The server says which system runs (`target_system`) and, under units, sends
/// the card's figures (`unit_target`). Three servers exist in the field at
/// once - one that predates both keys, a tiered one, a unit one - and the app
/// must draw the right card for each. The one that matters most is the oldest:
/// no keys at all has to mean the tier card, exactly as before.
void main() {
  late Directory tmp;

  setUpAll(() async {
    // ColorManager consults the panel theme flags in Hive; an open, empty box
    // is the normal path.
    tmp = await Directory.systemTemp.createTemp('appgo_unit_card_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
    // the unit card is the targets add-on's: it draws it through the agency's target-card place
    TargetsModule().registerDependencies(GetIt.instance);
  });

  tearDownAll(() async {
    await settleCacheSpaces();
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  /// The report every server version shares - the fields old builds read.
  Map<String, dynamic> legacyReport() => {
        'user_salary': {'cut_amount': 0, 'salary': 894.0},
        'request_leave_agency': null,
        'host_can_leave_agency': true,
        'diamonds': '127.5M',
        'live_minutes': '10:00:00',
        'active_days': '3',
        'current_target': {
          'level': null,
          'diamonds': 2850000,
          'dollar_value': 299.54,
          'hours': null,
          'days': null,
          'moment': null,
          'reel': null,
        },
        'is_current_achieved': true,
        'next_target': null,
        'achieved_diamonds': 127509857,
        'target_period': 'weekly',
        'period_start': '2026-09-21T00:00:00+00:00',
        'period_end': '2099-09-27T23:59:59+00:00',
        'window_diamonds': '4.2K',
        'window_live_minutes': '01:00:00',
        'window_salary': 12.5,
        'window_cut_amount': 0,
        'percentage_achieved': 100,
        'daly_reports': <dynamic>[],
      };

  Map<String, dynamic> unitBlock() => {
        'unit_diamonds': 6667,
        'host_amount_per_unit': '1.0000',
        'stats': {
          'today': {'diamonds': 25400, 'units': 2, 'dollars': '2.0000'},
          'week': {'diamonds': 5964575, 'units': 894, 'dollars': '894.0000'},
          'month': {'diamonds': 7000000, 'units': 1049, 'dollars': '1049.5000'},
        },
      };

  // ===========================================================================
  group('fromJson - the three servers in the field', () {
    test('a server that predates the keys means the tier card', () {
      final report = AgencyHostReportModel.fromJson(legacyReport());

      expect(report.targetSystem, isNull);
      expect(report.unitTarget, isNull);
      expect(report.isUnitSystem, isFalse);
      // Nothing old moved.
      expect(report.currentTarget?.diamonds, '2850000');
      expect(report.windowDiamonds, '4.2K');
    });

    test('a tiered server means the tier card', () {
      final report = AgencyHostReportModel.fromJson(
          {...legacyReport(), 'target_system': 'tiered', 'unit_target': null});

      expect(report.targetSystem, 'tiered');
      expect(report.unitTarget, isNull);
      expect(report.isUnitSystem, isFalse);
    });

    test('a unit server carries every figure of the unit card', () {
      final report = AgencyHostReportModel.fromJson(
          {...legacyReport(), 'target_system': 'unit', 'unit_target': unitBlock()});

      expect(report.isUnitSystem, isTrue);
      final u = UnitTargetStatsModel.fromJson(report.unitTarget)!;
      expect(u.unitDiamonds, 6667);
      expect(u.hostAmountPerUnit, '1.0000');
      expect(u.today.diamonds, 25400);
      expect(u.today.units, 2);
      expect(u.today.dollars, '2.0000');
      expect(u.week.diamonds, 5964575);
      expect(u.week.units, 894);
      expect(u.week.dollars, '894.0000');
      expect(u.month.dollars, '1049.5000');
    });

    test('`unit` without its figures falls back to the tier card', () {
      final report = AgencyHostReportModel.fromJson(
          {...legacyReport(), 'target_system': 'unit'});

      expect(report.isUnitSystem, isFalse);
    });
  });

  // ===========================================================================
  group('formatting', () {
    test('diamonds and dollars in full below 100K, short from it; cents cut, never rounded up', () {
      expect(formatDiamonds(25400), '25,400');
      expect(formatDiamonds(1250000), '1.2M');
      expect(formatDollars('99999.9999'), '99,999.99');
      expect(formatDollars('250000.5000'), '250K');
      expect(formatDollars('999999.9900'), '999.9K', reason: r'cut: never $1M the wallet did not receive');
      expect(formatDiamonds(5964575), '5.9M', reason: 'cut: never a target the host did not reach');
      expect(formatDollars('894.0000'), '894.00');
      expect(formatDollars('7.8399'), '7.83');
      expect(formatDollars('1049.5000'), '1,049.50');
      expect(formatDollars('0'), '0.00');
      expect(formatRateAmount('1.0000'), '1');
      expect(formatRateAmount('2.5000'), '2.5');
      expect(formatRateAmount('5.3336'), '5.3336');
      expect(formatRateAmount('10'), '10');
    });
  });

  // ===========================================================================
  Widget host(Widget child) => ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) => MaterialApp(
          home: Scaffold(body: SingleChildScrollView(child: child)),
        ),
      );

  AgencyHostReportState stateFor(Map<String, dynamic> json) =>
      AgencyHostReportState(
        requestState: RequestState.loaded,
        data: AgencyHostReportModel.fromJson(json),
      );

  String textOf(WidgetTester tester, String key) {
    final row = find.byKey(Key(key));
    final texts = find.descendant(of: row, matching: find.byType(Text));
    return tester.widgetList<Text>(texts).map((t) => t.data).join(' | ');
  }

  group('the card the host center draws', () {
    testWidgets('an older server draws the tier card', (tester) async {
      await tester.pumpWidget(host(HostCenterTargetCard(state: stateFor(legacyReport()))));
      await tester.pump();

      expect(find.byType(UnitTargetStatsCard), findsNothing);
      expect(find.text(AgencyStrings.achievedTarget), findsOneWidget);
    });

    testWidgets('a tiered server draws the tier card', (tester) async {
      await tester.pumpWidget(host(HostCenterTargetCard(
          state: stateFor({...legacyReport(), 'target_system': 'tiered', 'unit_target': null}))));
      await tester.pump();

      expect(find.byType(UnitTargetStatsCard), findsNothing);
      expect(find.text(AgencyStrings.achievedTarget), findsOneWidget);
    });

    testWidgets('a unit server draws the unit card, and no tier card', (tester) async {
      await tester.pumpWidget(host(HostCenterTargetCard(
          state: stateFor({...legacyReport(), 'target_system': 'unit', 'unit_target': unitBlock()}))));
      await tester.pump();

      expect(find.byType(UnitTargetStatsCard), findsOneWidget);
      expect(find.text(AgencyStrings.achievedTarget), findsNothing);
      expect(textOf(tester, 'unit-target-rate'), '6,667 diamonds = 1\$');
    });

    testWidgets("a unit's rate is a definition: written in full however big", (tester) async {
      await tester.pumpWidget(host(HostCenterTargetCard(
          state: stateFor({...legacyReport(), 'target_system': 'unit', 'unit_target': {...unitBlock(), 'unit_diamonds': 1250000}}))));
      await tester.pump();

      expect(textOf(tester, 'unit-target-rate'), '1,250,000 diamonds = 1\$');
    });

    testWidgets('the tabs switch between today, this week and this month', (tester) async {
      await tester.pumpWidget(host(HostCenterTargetCard(
          state: stateFor({...legacyReport(), 'target_system': 'unit', 'unit_target': unitBlock()}))));
      await tester.pump();

      expect(textOf(tester, 'unit-target-diamonds'), contains('25,400'));
      expect(textOf(tester, 'unit-target-dollars'), contains('\$2.00'));

      await tester.tap(find.text(TargetsStrings.thisWeek));
      await tester.pumpAndSettle();
      expect(textOf(tester, 'unit-target-diamonds'), contains('5.9M'));
      expect(textOf(tester, 'unit-target-dollars'), contains('\$894.00'));

      await tester.tap(find.text(TargetsStrings.thisMonth));
      await tester.pumpAndSettle();
      expect(textOf(tester, 'unit-target-diamonds'), contains('7M'));
      expect(textOf(tester, 'unit-target-dollars'), contains('\$1,049.50'));

      await tester.tap(find.text(StringManager.today));
      await tester.pumpAndSettle();
      expect(textOf(tester, 'unit-target-diamonds'), contains('25,400'));
    });
  });

  // ===========================================================================
  group('the data section above the card', () {
    testWidgets('an older server keeps the window figures, earnings and countdown',
        (tester) async {
      // The existing countdown tile overflows under the test font (Ahem draws
      // every glyph a full em wide); that is layout noise, not this contract.
      final original = FlutterError.onError;
      FlutterError.onError = (details) {
        if (details.exceptionAsString().contains('overflowed')) return;
        original?.call(details);
      };

      await tester.pumpWidget(host(MonthlyData(state: stateFor(legacyReport()))));
      await tester.pump();
      FlutterError.onError = original;

      expect(find.text(AgencyStrings.weeklyData), findsOneWidget);
      expect(find.text(AgencyStrings.targetEarnings), findsOneWidget);
      expect(find.text('4.2K'), findsOneWidget);
      expect(find.text('01:00:00'), findsOneWidget);
      expect(find.byType(TargetWindowCountdownCard), findsOneWidget);
    });

    testWidgets('a server that ships the whole numbers (agencies 1.8.14): the window figure through AppNum, cut', (tester) async {
      final original = FlutterError.onError;
      FlutterError.onError = (details) {
        if (details.exceptionAsString().contains('overflowed')) return;
        original?.call(details);
      };

      await tester.pumpWidget(host(MonthlyData(
          state: stateFor({...legacyReport(), 'window_diamonds_raw': 5964575, 'diamonds_raw': 127509857}))));
      await tester.pump();
      FlutterError.onError = original;

      expect(find.text('5.9M'), findsOneWidget, reason: 'the whole number, cut: never 6M');
      expect(find.text('4.2K'), findsNothing, reason: 'the server text is the fallback only');
    });

    testWidgets('under units, the month whole number', (tester) async {
      await tester.pumpWidget(host(MonthlyData(state: stateFor(
          {...legacyReport(), 'target_system': 'unit', 'unit_target': unitBlock(), 'diamonds_raw': 99999, 'window_diamonds_raw': 4250}))));
      await tester.pump();

      expect(find.text('99,999'), findsOneWidget, reason: "the month's whole number in full, not the server's 127.5M");
      expect(find.text('127.5M'), findsNothing);
      expect(find.text('4,250'), findsNothing, reason: 'under units the card is the month, never the window');
    });

    testWidgets('under units it is the month: no earnings tile, no countdown',
        (tester) async {
      await tester.pumpWidget(host(MonthlyData(
          state: stateFor({...legacyReport(), 'target_system': 'unit', 'unit_target': unitBlock()}))));
      await tester.pump();

      expect(find.text(AgencyStrings.mounthlyData), findsOneWidget);
      expect(find.text(AgencyStrings.weeklyData), findsNothing);
      expect(find.text(AgencyStrings.targetEarnings), findsNothing);
      expect(find.byType(TargetWindowCountdownCard), findsNothing);
      // The month's gifts and mic time, never the window's.
      expect(find.text('127.5M'), findsOneWidget);
      expect(find.text('10:00:00'), findsOneWidget);
      expect(find.text('4.2K'), findsNothing);
      expect(find.text(AgencyStrings.receivedGifts), findsOneWidget);
      expect(find.text(AgencyStrings.onMicTime), findsOneWidget);
    });
  });
}

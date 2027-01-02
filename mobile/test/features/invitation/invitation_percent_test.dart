// The commission rate is a decimal: the panel field takes 2.5, the summary answers `commission_percent: 2.5`, and the rate booked on each
// charge is a DECIMAL column that the driver hands over as the string "2.50" (`parent_percentage`). The app rounded both to a whole number,
// so a rate of 2.5% was printed as 3%: a figure about the person's money that was not the one the server holds. Both are read as the number
// they hold and printed as it is (2.5, 12.75), without the zeros after the point (10.00 is 10).
//
// The screens are driven the way the app drives them: the real module (use cases, repository, data source) over a server that answers what
// the server answers; only the network is scripted.
//
// Mutation: read the rate with `.round()` again in EarnInviteModel / InvitationUsersModel and the three screen tests fail; print it with
// `toString()` of an int again and they fail too; make InvitationNumber.text drop the decimals and the formatter test fails.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/data/model/earn_invite_model.dart';
import 'package:general/src/features/invitation/invitation_number.dart';
import 'package:general/src/features/invitation/presentation/view/invite_bonus_screen.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/parent_users_screen.dart';

import 'invitation_fakes.dart';

/// The summary body with the keys the server's own test run printed; [percent] is what `commission_percent` holds.
Map<String, dynamic> _summary(Object? percent) => {
      'success': true,
      'message': '',
      'data': {
        'accumulated_commission': 12500,
        'extractable_now': 12500,
        'withdrawal_limit': 50000,
        'stop_invite_code': false,
        'commission_percent': percent,
        'total_earned': 184200,
        'day_earned': 3500,
        'total_invited': 37,
        'day_invited': 2,
      },
      'paginates': null,
    };

const _rules = <String, dynamic>{'success': true, 'message': '', 'data': 'Invite friends and earn a share of what they charge.', 'paginates': null};

/// The invitees list as `GET /user-earn-from-invitation` answers it: the two DECIMAL columns are strings.
Map<String, dynamic> _list(List<(String charge, String percentage)> rows) => {
      'success': true,
      'message': '',
      'data': [
        for (var i = 0; i < rows.length; i++)
          {
            'id': 80 + i,
            'user_id': 121 + i,
            'parent_id': 120,
            'updated_at': '2026-11-04T10:31:02.000000Z',
            'user_charge': rows[i].$1,
            'parent_percentage': rows[i].$2,
            'user': {'id': 121 + i, 'name': 'Invitee $i', 'uid': '${5520917 + i}', 'profile': null},
          },
      ],
      'paginates': null,
    };

void main() {
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = Directory.systemTemp.createTempSync('invite_percent_hive_');
    Hive.init(hiveDir.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'en');
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // The temp folder is the OS's to clean.
    }
  });

  Future<void> pumpHome(WidgetTester tester, ScriptedServer server, Widget home) async {
    MyDataModel.fromJson(const <String, dynamic>{'id': 482913, 'name': 'Dina'});
    addTearDown(() => MyDataModel.getInstance().clearInstance());
    await registerInvitationOver(server);
    addTearDown(di.reset);
    tester.view.physicalSize = const Size(600, 1500);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(600, 1500),
      builder: (_, __) => MaterialApp(theme: LightTheme.theme, home: home),
    ));
    for (var i = 0; i < 6; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  // One screen per rate: a second pumpWidget of the same screen keeps the first one's state, which has asked for nothing.
  const rates = <(Object sent, String shown)>[
    (2.5, '2.5%'),
    (12.75, '12.75%'),
    (0.5, '0.5%'),
    (10, '10%'),
    (10.0, '10%'),
    ('10.00', '10%'),
    ('2.50', '2.5%'),
  ];
  for (final (sent, shown) in rates) {
    testWidgets('the hero card prints a commission of $sent as $shown', (tester) async {
      await pumpHome(tester, ScriptedServer({'GET /invitations/summary': [_summary(sent)], 'GET /explain-invitation': [_rules]}), const InviteBonusScreen());

      expect(find.text(shown), findsOneWidget);
      final rounded = '${InvitationNumber.read(sent).round()}%';
      if (rounded != shown) {
        expect(find.text(rounded), findsNothing, reason: 'the rate rounded to a whole number');
      }
    });
  }

  testWidgets('the invitees list prints the rate and the charge of each row as the server holds them', (tester) async {
    await pumpHome(
      tester,
      ScriptedServer({
        'GET /user-earn-from-invitation': [
          _list([('100.00', '2.50'), ('48000.00', '12.75'), ('0.00', '10.00'), ('250.50', '0.50')]),
        ],
      }),
      const ParentUsersScreen(),
    );

    expect(find.text('2.5'), findsOneWidget, reason: '"2.50" is 2.5');
    expect(find.text('12.75'), findsOneWidget);
    expect(find.text('10'), findsOneWidget, reason: '"10.00" is 10');
    expect(find.text('0.5'), findsOneWidget);
    expect(find.text('100'), findsOneWidget);
    expect(find.text('48000'), findsOneWidget);
    expect(find.text('250.5'), findsOneWidget, reason: 'a charge with a fraction is not rounded either');
    for (final rounded in ['3', '13', '1', '251']) {
      expect(find.text(rounded), findsNothing, reason: 'a figure the server did not send: $rounded');
    }
  });

  test('the summary reads the rate as the number it holds', () {
    EarnInviteModel read(Object? percent) => EarnInviteModel.fromMap((_summary(percent)['data'] as Map).cast<String, dynamic>());

    expect(read(2.5).commissionPercent, 2.5);
    expect(read('2.50').commissionPercent, 2.5);
    expect(read(10).commissionPercent, 10);
    expect(read(null).commissionPercent, 0, reason: 'no rate set');
    expect(read('n/a').commissionPercent, 0, reason: 'nothing to read stays 0, it does not throw');
    expect(read(2.5).claimableIncome, 12500, reason: 'the coin figures are whole coins and read as before');
  });

  test('a number is printed with its decimals and without a point when it is whole', () {
    const shown = <(num, String)>[(10, '10'), (10.0, '10'), (2.5, '2.5'), (12.75, '12.75'), (0.5, '0.5'), (0, '0'), (250000, '250000'), (48000.0, '48000'), (99.99, '99.99')];
    for (final (value, text) in shown) {
      expect(InvitationNumber.text(value), text, reason: '$value');
    }
    expect(InvitationNumber.read(' 7 '), 7);
    expect(InvitationNumber.read(true), 0);
  });
}

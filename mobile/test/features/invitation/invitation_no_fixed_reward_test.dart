// Owner 11-16: entering a friend's code pays nobody anything (fake accounts minted coins with it). The app has no welcome bonus to claim, no
// text that promises a reward, and no call of the claim route; the inviter's commission and its extract button stay.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/invitation_strings.dart';
import 'package:general/src/features/invitation/presentation/view/invite_bonus_screen.dart';

import 'invitation_fakes.dart';

void main() {
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = Directory.systemTemp.createTempSync('invite_noreward_hive_');
    Hive.init(hiveDir.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'ar');
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // The temp folder is the OS's to clean.
    }
  });

  Future<void> pumpScreen(WidgetTester tester, ScriptedServer server) async {
    MyDataModel.fromJson(const <String, dynamic>{'id': 482913, 'name': 'Dina'});
    addTearDown(() => MyDataModel.getInstance().clearInstance());
    await registerInvitationOver(server);
    addTearDown(di.reset);
    tester.view.physicalSize = const Size(375, 1500);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 1500),
      builder: (_, __) => MaterialApp(
        theme: LightTheme.theme,
        builder: (ctx, w) => Directionality(textDirection: TextDirection.rtl, child: w!),
        home: const InviteBonusScreen(),
      ),
    ));
    for (var i = 0; i < 6; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  // The old server's summary: the keys of a server that still answers the welcome bonus (a server not yet upgraded) must not bring a claim button back.
  const oldSummary = <String, dynamic>{
    'success': true,
    'message': '',
    'data': {
      'accumulated_commission': 12500,
      'extractable_now': 12500,
      'invitee_bonus': 2000,
      'has_invitee_bonus': true,
      'withdrawal_limit': 50000,
      'stop_invite_code': false,
      'commission_percent': 10,
      'total_earned': 184200,
      'day_earned': 3500,
      'total_invited': 37,
      'day_invited': 2,
    },
    'paginates': null,
  };
  const rules = <String, dynamic>{'success': true, 'message': '', 'data': 'Invite friends and earn a share of what they charge.', 'paginates': null};

  testWidgets('the income card has the extract button and no welcome bonus row, even when a not yet upgraded server still sends one', (tester) async {
    await pumpScreen(tester, ScriptedServer({'GET /invitations/summary': [oldSummary], 'GET /explain-invitation': [rules]}));

    expect(find.text('Extract Coins'), findsOneWidget);
    expect(find.text('2000'), findsNothing, reason: 'the old bonus amount is not drawn');
    expect(find.byIcon(Icons.card_giftcard), findsNothing);
    expect(tester.widgetList<AppButton>(find.byType(AppButton)), hasLength(2), reason: 'extract and watch');
  });

  testWidgets('the redeem dialog says what a code does (links the accounts) and promises no reward', (tester) async {
    await pumpScreen(tester, ScriptedServer({'GET /invitations/summary': [oldSummary], 'GET /explain-invitation': [rules]}));

    await tester.tap(find.byIcon(Icons.edit_outlined));
    for (var i = 0; i < 6; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }

    expect(find.text(InvitationStrings.enterInvitationCode), findsOneWidget);
    final texts = tester.widgetList<Text>(find.descendant(of: find.byType(AppDialog), matching: find.byType(Text))).map((t) => (t.data ?? '').toLowerCase());
    for (final t in texts) {
      expect(t, isNot(contains('reward')), reason: 'the dialog promises a reward: $t');
      expect(t, isNot(contains('award')), reason: 'the dialog promises an award: $t');
    }
  });

  test('the feature names no welcome bonus, no claim route and no reward promise in its code', () {
    const gone = ['claimBonus', 'oneTimeBonus', 'invitee_bonus', 'bonus/claim', 'ClaimInviteBonus', 'claimableBonus', 'receive the reward', 'Receive Award', 'One-time welcome'];
    final hits = <String>[];
    for (final f in Directory('lib/src/features/invitation').listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart'))) {
      final text = f.readAsStringSync();
      for (final word in gone) {
        if (text.contains(word)) hits.add('${f.path}: $word');
      }
    }
    expect(hits, isEmpty);
  });
}

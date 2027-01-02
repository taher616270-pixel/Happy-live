// Extract answers with a sentence, and the screen shows that sentence as a toast: the server's `message` of the
// 200 that paid, or of the 422 that refused. The screen is driven the way the app drives it: the real module (use cases, repository, data
// source) over a server that answers what the server answers; only the network is scripted.
//
// The screen listened to its requests with ONE else-if chain. A request state is sticky (it stays "loaded" until that same request
// runs again), so once any request had settled, every later toast repeated THAT request's sentence: the second action of a visit (the
// redeem after an extract) never showed its own sentence.
//
// Mutation: put the single `listener` chain back in InviteBonusScreen (extract, then add) and the "second action" test fails.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/presentation/view/invite_bonus_screen.dart';

import 'invitation_fakes.dart';

/// The summary the screen opens with, with the keys the server's own test run printed: 12500 to extract, so the button is there.
const _summary = <String, dynamic>{
  'success': true,
  'message': '',
  'data': {
    'accumulated_commission': 12500,
    'extractable_now': 12500,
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

const _rules = <String, dynamic>{'success': true, 'message': '', 'data': 'Invite friends and earn a share of what they charge.', 'paginates': null};

/// What the server answers when it paid, as the server's own test run printed it: a 200 with the sentence in `message` and the outcome in
/// `data.status` (a refusal is the same body with `success: false`, `status: empty` or `limit_exceeded`, and a 422).
Map<String, dynamic> _paid(String sentence) => {
      'success': true,
      'message': sentence,
      'data': {'status': 'success', 'claimed': 12500, 'balance': 12500, 'withdrawal_limit': 50000},
      'paginates': null,
    };

/// What the server answers when it takes a friend's code (`GET add-code-invitation`), as its own test run printed it.
Map<String, dynamic> _accepted(String sentence) => {
      'success': true,
      'message': sentence,
      'data': {'reason': 'success', 'code': friendsCode},
      'paginates': null,
    };

/// The code a friend gave: not the user's own (482913 on the card), so it is redeemable.
const friendsCode = '7316402';

void main() {
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = Directory.systemTemp.createTempSync('invite_toast_hive_');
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

  Future<void> pumpScreen(WidgetTester tester, {List<Object> extract = const [], List<Object> redeem = const []}) async {
    MyDataModel.fromJson(const <String, dynamic>{'id': 482913, 'name': 'Dina'});
    addTearDown(() => MyDataModel.getInstance().clearInstance());
    addTearDown(AppToast.resetForTest);
    await registerInvitationOver(ScriptedServer({
      'GET /invitations/summary': [_summary],
      'GET /explain-invitation': [_rules],
      'POST /invitations/extract': [...extract],
      'GET /add-code-invitation?code=$friendsCode': [...redeem],
    }));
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
    await frames(tester, const Duration(milliseconds: 600));
  }

  Future<void> press(WidgetTester tester, String label) async {
    await tester.tap(find.text(label));
    await tester.pump();
  }

  /// Frames until [sentence] is on screen, then it is there exactly once and none of [notShown] is. A success sentence waits behind the
  /// "please wait" toast of its request (2 s), unless that toast was shown a moment ago and is not shown twice: the time it takes to appear
  /// is not fixed, so it is waited for, up to 6 s.
  Future<void> expectToast(WidgetTester tester, String sentence, {List<String> notShown = const []}) async {
    for (var left = const Duration(seconds: 6); left > Duration.zero && find.text(sentence).evaluate().isEmpty; left -= const Duration(milliseconds: 100)) {
      await tester.pump(const Duration(milliseconds: 100));
    }
    expect(find.text(sentence), findsOneWidget, reason: 'the toast of the action that just ran');
    for (final other in notShown) {
      expect(find.text(other), findsNothing, reason: 'the sentence of an earlier action is not the toast of this one');
    }
  }

  /// The longest toast (a refusal, 6 s) is gone and its card has left the overlay.
  Future<void> toastsGone(WidgetTester tester) => frames(tester, const Duration(seconds: 9));

  const accepted = 'تم قبول كود الدعوة.';
  const paid = 'تمت إضافة 12500 كوينز إلى رصيدك.';
  const nothingToExtract = 'ليس لديك دخل من الدعوات لاستخراجه بعد.';

  testWidgets('extract that pays shows the sentence of the server', (tester) async {
    await pumpScreen(tester, extract: [_paid(paid)]);

    await press(tester, 'Extract Coins');

    await expectToast(tester, paid);
  });

  testWidgets('extract that is refused (422) shows the reason of the server', (tester) async {
    await pumpScreen(tester, extract: [const Refusal(nothingToExtract)]);

    await press(tester, 'Extract Coins');

    await expectToast(tester, nothingToExtract);
  });

  testWidgets('second action: the redeem of a friend\'s code after a paid extract shows "code accepted", not the extract\'s sentence', (tester) async {
    await pumpScreen(tester, extract: [_paid(paid)], redeem: [_accepted(accepted)]);
    await press(tester, 'Extract Coins');
    await expectToast(tester, paid);
    await toastsGone(tester);

    await tester.tap(find.byIcon(Icons.edit_outlined));
    await frames(tester, const Duration(milliseconds: 600));
    await tester.enterText(find.byType(TextField), friendsCode);
    await tester.tap(find.descendant(of: find.byType(AppDialog), matching: find.byType(AppButton)));
    await tester.pump();

    await expectToast(tester, accepted, notShown: [paid]);
  });

  testWidgets('the same action twice: each answer shows its own sentence', (tester) async {
    await pumpScreen(tester, extract: [_paid(paid), const Refusal(nothingToExtract)]);
    await press(tester, 'Extract Coins');
    await expectToast(tester, paid);
    await toastsGone(tester);

    await press(tester, 'Extract Coins');

    await expectToast(tester, nothingToExtract, notShown: [paid]);
  });
}

/// [span] of time as 100 ms frames (a toast's entry and exit are animations, one long pump would not draw them).
Future<void> frames(WidgetTester tester, Duration span) async {
  for (var left = span; left > Duration.zero; left -= const Duration(milliseconds: 100)) {
    await tester.pump(const Duration(milliseconds: 100));
  }
}

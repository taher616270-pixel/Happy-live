// What the invitation screens say in English. The app's source texts are English, and the English reader sees them as they are, so they are
// words of a sentence: "Profit operation", "Coins charged", "Percentage", "Earned today". They were keys written for a lookup ("profit process ",
// "coins charged ", "percentage", "Day earned", "Day invited"): lower case, a space at the end, and a word order no one says.
//
// The two screens that carried them are drawn with no bundle loaded, the way the English reader has them, and no text on them begins in
// lower case (a name, a figure or a capital).
//
// Mutation: put "profit process " back in InvitationStrings.profitProcess (or "Day earned" in dayEarned) and the tests fail.

import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/my_invitations_card.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/parent_users_screen.dart';

import 'invitation_fakes.dart';

void main() {
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = Directory.systemTemp.createTempSync('invite_english_hive_');
    Hive.init(hiveDir.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'en');
    Localization.load(const Locale('en'), translations: Translations(const <String, dynamic>{}));
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // The temp folder is the OS's to clean.
    }
  });

  Future<void> pump(WidgetTester tester, Widget home, {bool card = true}) async {
    MyDataModel.fromJson(const <String, dynamic>{'id': 482913, 'name': 'Dina'});
    addTearDown(() => MyDataModel.getInstance().clearInstance());
    await registerFakeInvitation();
    addTearDown(di.reset);
    tester.view.physicalSize = const Size(600, 1500);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(600, 1500),
      builder: (_, __) => MaterialApp(
        theme: LightTheme.theme,
        home: card ? Scaffold(body: SingleChildScrollView(child: home)) : home,
      ),
    ));
    for (var i = 0; i < 4; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  /// The texts on screen that begin in lower case (a letter a to z).
  List<String> lowerCased(WidgetTester tester) =>
      tester.widgetList<Text>(find.byType(Text)).map((t) => t.data ?? '').where((t) => RegExp('^[a-z]').hasMatch(t)).toList();

  testWidgets('the invitee row reads Profit operation, User ID, Coins charged, Percentage', (tester) async {
    await pump(tester, const ParentUsersScreen(), card: false);

    expect(find.text('Profit operation'), findsNWidgets(3), reason: 'one per row');
    expect(find.text('User ID'), findsNWidgets(3));
    expect(find.text('Coins charged'), findsNWidgets(3));
    expect(find.text('Percentage'), findsNWidgets(3));
    expect(lowerCased(tester), isEmpty);
  });

  testWidgets('the My Invitations card reads Total invited, Total earned, Invited today, Earned today', (tester) async {
    await pump(tester, const MyInvitationsCard());

    expect(find.text('Total invited'), findsOneWidget);
    expect(find.text('Total earned'), findsOneWidget);
    expect(find.text('Invited today'), findsOneWidget);
    expect(find.text('Earned today'), findsOneWidget);
    expect(lowerCased(tester), isEmpty);
  });
}

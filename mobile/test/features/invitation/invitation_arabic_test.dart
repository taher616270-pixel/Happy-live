// What the invitation screens say in Arabic, with the feature's own bundle loaded the way the app loads it. The base file is not in the
// tree, so a key of the base (the submit button of the dialog) is not drawn here. Only this feature's bundle is loaded, so a line of it
// is judged on its own: a key that another feature also defines would be overwritten by the last file in the merged map.

import 'dart:convert';
import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/invite_commission_card.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/my_invitations_card.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/parent_users_screen.dart';

import 'invitation_fakes.dart';
import '../../support/translation_files.dart';

void main() {
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = Directory.systemTemp.createTempSync('invite_arabic_hive_');
    Hive.init(hiveDir.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'ar');
    Localization.load(const Locale('ar'), translations: Translations(translationsOf('ar')));
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // The temp folder is the OS's to clean.
    }
  });

  /// [width] is the logical width of the surface and the design width: the test font draws every letter a full em wide, so the long Arabic
  /// labels of the invitee row need a wide surface or the row overflows (a phone draws them in half the space).
  Future<void> pump(WidgetTester tester, Widget home, {bool card = true, double width = 375}) async {
    MyDataModel.fromJson(const <String, dynamic>{'id': 482913, 'name': 'Dina'});
    addTearDown(() => MyDataModel.getInstance().clearInstance());
    await registerFakeInvitation();
    addTearDown(di.reset);
    tester.view.physicalSize = Size(width, 1500);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: Size(width, 1500),
      builder: (_, __) => MaterialApp(
        theme: LightTheme.theme,
        builder: (ctx, w) => Directionality(textDirection: TextDirection.rtl, child: w!),
        home: card ? Scaffold(body: SingleChildScrollView(child: home)) : home,
      ),
    ));
    for (var i = 0; i < 4; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  testWidgets('the button of the My Invitations card says «عرض» (View), not «يشاهد» (Watch)', (tester) async {
    await pump(tester, const MyInvitationsCard());

    expect(find.descendant(of: find.byType(AppButton), matching: find.text('عرض')), findsOneWidget);
    expect(find.text('يشاهد'), findsNothing);
  });

  testWidgets('the invitee row names the user\'s number with the English term: «رقم المستخدم (ID)», not «معرف المستخدم»', (tester) async {
    await pump(tester, const ParentUsersScreen(), card: false, width: 1200);

    expect(find.text('رقم المستخدم (ID)'), findsNWidgets(3), reason: 'one per invitee');
    expect(find.text('معرف المستخدم'), findsNothing, reason: 'the retired word');
  });

  testWidgets('the invitee row says «الكوينز المشحونة» for what the invitee charged, not the word-for-word «العملات المعدنية»', (tester) async {
    await pump(tester, const ParentUsersScreen(), card: false, width: 1200);

    expect(find.text('الكوينز المشحونة'), findsNWidgets(3), reason: 'one per invitee');
    expect(find.textContaining('المعدنية'), findsNothing, reason: '"metal coins": a coin of money, not of the app');
  });

  testWidgets('the code has one name, «كود الدعوة»: the chip, the discs and the dialog say it, none says «رمز»', (tester) async {
    await pump(tester, InviteCommissionCard(onShare: () async {}));

    expect(find.text('كود الدعوة'), findsNWidgets(2), reason: 'the chip, and the label of the copy disc');
    expect(find.text('أدخل كود الدعوة'), findsOneWidget, reason: 'the label of the third disc');

    await tester.tap(find.byIcon(Icons.edit_outlined));
    for (var i = 0; i < 6; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }

    expect(find.text('أدخل كود دعوة صديقك لربط حسابك بحسابه.'), findsOneWidget, reason: 'the line of the dialog');
    expect(find.text('أدخل الكود'), findsOneWidget, reason: 'the hint of the field');
    final drawn = tester.widgetList<Text>(find.byType(Text)).map((t) => t.data ?? '').where((t) => t.contains('رمز'));
    expect(drawn, isEmpty, reason: 'a text of the screen that calls the code «رمز»');
  });

  group('the bundle', () {
    final source = File('lib/src/features/invitation/invitation_strings.dart').readAsStringSync();
    // the feature's own module bundle on the server: the texts of the feature and of no other
    final server = Platform.environment['I18N_SERVER_REPO'];
    final bundle = server == null ? <String, dynamic>{} : jsonDecode(File('$server/Modules/Invitation/Resources/i18n/app/ar.json').readAsStringSync()) as Map<String, dynamic>;
    final keys = RegExp(r'''static const String (\w+)\s*=\s*(['"])(.*?)\2\s*;''', dotAll: true).allMatches(source).map((m) => m.group(3)!).toList();

    test('every text the feature draws has its Arabic in the bundle', () {
      expect(keys.length, greaterThanOrEqualTo(26));
      expect(keys.where((k) => !bundle.containsKey(k)), isEmpty);
      expect(keys.where((k) => bundle[k] is! String || (bundle[k] as String).trim().isEmpty), isEmpty);
    });

    test('holds the texts the feature draws and nothing else: an entry nothing looks up is a dead translation', () {
      expect(bundle.keys.where((k) => !keys.contains(k)), isEmpty);
    });

    test('calls the code «كود», never «رمز» (one name per concept; the owner says «كود الدعوة»)', () {
      expect(bundle.entries.where((e) => (e.value as String).contains('رمز')).map((e) => e.key), isEmpty);
    });

    test('has an English source that reads as English: it begins with a capital and has no space around it', () {
      // the tail of a sentence the screen builds ("You can extract up to 50000 coins per request.") begins in lower case on purpose
      const tails = {'coins per request.'};
      expect(keys.where((k) => k != k.trim()), isEmpty, reason: 'a space around a key');
      expect(keys.where((k) => !tails.contains(k) && k[0] != k[0].toUpperCase()), isEmpty, reason: 'a text that begins in lower case');
    });
  }, skip: Platform.environment['I18N_SERVER_REPO'] == null ? 'set I18N_SERVER_REPO to the backend checkout' : null);
}

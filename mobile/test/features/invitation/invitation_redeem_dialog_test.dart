// The dialog that takes a friend's invitation code is the kit's: an AppDialog with an AppTextField and the kit's primary button, not an
// AlertDialog with a TextField of its own. What it does stays what it did: the trimmed code goes to the one add-code call and the dialog
// closes; nothing typed closes it with the "enter a valid code" toast and sends nothing; a tap outside closes it and sends nothing.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/presentation/view/invite_bonus_screen.dart';

import 'invitation_fakes.dart';

void main() {
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = Directory.systemTemp.createTempSync('invite_dialog_hive_');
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

  late FakeInvitationRepo repo;

  Future<void> pumpScreen(WidgetTester tester) async {
    MyDataModel.fromJson(const <String, dynamic>{'id': 482913, 'name': 'Dina'});
    addTearDown(() => MyDataModel.getInstance().clearInstance());
    repo = await registerFakeInvitation();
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
    await settle(tester);
  }

  Future<void> openDialog(WidgetTester tester) async {
    await tester.tap(find.byIcon(Icons.edit_outlined));
    await settle(tester);
  }

  Finder submit() => find.descendant(of: find.byType(AppDialog), matching: find.byType(AppButton));

  testWidgets('it is the kit\'s dialog and the kit\'s field: no AlertDialog, no TextField of its own', (tester) async {
    await pumpScreen(tester);
    await openDialog(tester);

    expect(find.byType(AppDialog), findsOneWidget);
    expect(find.byType(AlertDialog), findsNothing);
    final field = find.descendant(of: find.byType(AppDialog), matching: find.byType(AppTextField));
    expect(field, findsOneWidget);
    expect(find.byType(TextField), findsOneWidget, reason: 'the only TextField on screen is the one inside the kit\'s field');
    expect(find.descendant(of: field, matching: find.byType(TextField)), findsOneWidget);
    expect(tester.widget<AppButton>(submit()).variant, AppButtonVariant.primary);
  });

  testWidgets('the trimmed code goes to the add-code call, once, and the dialog closes', (tester) async {
    await pumpScreen(tester);
    await openDialog(tester);

    await tester.enterText(find.byType(TextField), '  482913  ');
    await tester.tap(submit());
    await settle(tester);

    expect(repo.codes, ['482913']);
    expect(find.byType(AppDialog), findsNothing);
  });

  for (final typed in const ['', '   ']) {
    testWidgets('nothing typed (${typed.isEmpty ? 'empty' : 'blanks'}): the dialog closes, the toast asks for a valid code, nothing is sent', (tester) async {
      await pumpScreen(tester);
      await openDialog(tester);

      await tester.enterText(find.byType(TextField), typed);
      await tester.tap(submit());
      await settle(tester);

      expect(repo.codes, isEmpty);
      expect(find.byType(AppDialog), findsNothing);
      expect(find.text('Enter a valid code'), findsOneWidget);
    });
  }

  testWidgets('a tap outside closes the dialog and sends nothing', (tester) async {
    await pumpScreen(tester);
    await openDialog(tester);
    await tester.enterText(find.byType(TextField), '482913');

    await tester.tapAt(const Offset(4, 4));
    await settle(tester);

    expect(find.byType(AppDialog), findsNothing);
    expect(repo.codes, isEmpty);
  });
}

/// A few frames: the dialog's route animation and the toast's entry.
Future<void> settle(WidgetTester tester) async {
  for (var i = 0; i < 6; i++) {
    await tester.pump(const Duration(milliseconds: 100));
  }
}

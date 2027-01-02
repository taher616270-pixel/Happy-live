// The commission card has three round actions in a row (share, copy the code, fill in a friend's code), each with a label under its disc. The
// labels are words of the reader's language, so they do not wrap alike: in English "Share & Invite Friends" and "Fill in Invitation Code" take two
// lines and "Invitation Code" one. The row centred its columns, so the shorter one hung lower and its disc sat below the other two (seen in the
// English shot of 11-04). The discs share one top edge whatever the labels do.
//
// The labels are given to the card the way the app gives them, through the translation of the language, and two are long and one short, so the
// test does not depend on the width of a font.
//
// Mutation: take `crossAxisAlignment: CrossAxisAlignment.start` off the row of discs (it is centred again) and the test fails.

import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/invite_commission_card.dart';

import 'invitation_fakes.dart';

void main() {
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = Directory.systemTemp.createTempSync('invite_discs_hive_');
    Hive.init(hiveDir.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'en');
    Localization.load(const Locale('en'), translations: Translations(const <String, dynamic>{
      'Share & Invite Friends': 'Share and invite all your friends and family',
      'Invitation Code': 'Copy',
      'Fill in Invitation Code': 'Fill in the invitation code your friend gave you',
    }));
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // The temp folder is the OS's to clean.
    }
  });

  testWidgets('the three round actions share one top edge when their labels wrap differently', (tester) async {
    MyDataModel.fromJson(const <String, dynamic>{'id': 482913, 'name': 'Dina'});
    addTearDown(() => MyDataModel.getInstance().clearInstance());
    await registerFakeInvitation();
    addTearDown(di.reset);
    tester.view.physicalSize = const Size(375, 1500);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 1500),
      builder: (_, __) => MaterialApp(
        theme: LightTheme.theme,
        home: Scaffold(body: SingleChildScrollView(child: InviteCommissionCard(onShare: () async {}))),
      ),
    ));
    for (var i = 0; i < 4; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }

    final longLabel = find.text('Share and invite all your friends and family');
    // the chip above the discs says the same word: the label of the disc is the last of the two
    final shortLabel = find.text('Copy').last;
    expect(tester.getSize(longLabel).height, greaterThan(tester.getSize(shortLabel).height), reason: 'the labels do not wrap alike: that is the case');

    final tops = [Icons.share_outlined, Icons.copy_rounded, Icons.edit_outlined].map((icon) => tester.getTopLeft(find.byIcon(icon)).dy).toList();
    expect(tops[1], closeTo(tops[0], 0.5), reason: 'the middle disc hangs lower than the first');
    expect(tops[2], closeTo(tops[0], 0.5), reason: 'the last disc hangs lower than the first');
  });
}

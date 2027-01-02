// The invitees list with nothing in it. The screen asked AppAsyncView for its empty state with a blank title and a blank message
// (`title: ''`), so a person who had earned nothing yet saw an icon and no words. It is the kit's quiet empty state now (AppEmptyState on its
// accent disc) and it says what the list is for: no earnings yet, and that a friend's charge is what fills it.
//
// The screen is driven the way the app drives it: the real module over a server that answers `data: []`; only the network is scripted.
// Before the answer the screen is loading, not empty: the words of an empty list are not on screen for the frame that comes first.
//
// Mutation: put `title: ''` back in the empty state (no `childEmpty`) and both tests fail; make the request start as `RequestState.empty`
// again in SendInviteState and the "loading first" test fails.

import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/parent_users_screen.dart';

import 'invitation_fakes.dart';
import '../../support/translation_files.dart';

const _nothingYet = <String, dynamic>{'success': true, 'message': '', 'data': <dynamic>[], 'paginates': null};

void main() {
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = Directory.systemTemp.createTempSync('invite_empty_hive_');
    Hive.init(hiveDir.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // The temp folder is the OS's to clean.
    }
  });

  /// The screen over a server whose list is empty, pumped once: the request is not answered yet.
  Future<void> openScreen(WidgetTester tester, {required String lang, Map<String, dynamic> words = const {}}) async {
    // the box is written on the real clock: a test body runs on a fake one, where a file write never completes
    await tester.runAsync(() => Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, lang));
    Localization.load(Locale(lang), translations: Translations(words));
    await registerInvitationOver(ScriptedServer({'GET /user-earn-from-invitation': [_nothingYet]}));
    addTearDown(di.reset);
    tester.view.physicalSize = const Size(375, 900);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 900),
      builder: (_, __) => MaterialApp(
        theme: LightTheme.theme,
        builder: (ctx, w) => Directionality(textDirection: lang == 'ar' ? TextDirection.rtl : TextDirection.ltr, child: w!),
        home: const ParentUsersScreen(),
      ),
    ));
  }

  Future<void> answered(WidgetTester tester) async {
    for (var i = 0; i < 6; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  testWidgets('an empty list says, in English, that there are no earnings yet and what fills it', (tester) async {
    await openScreen(tester, lang: 'en');

    expect(find.text('No earnings yet'), findsNothing, reason: 'the request has not been answered: the screen is loading, not empty');
    expect(find.byType(AppLoading), findsOneWidget);

    await answered(tester);

    expect(find.byType(AppLoading), findsNothing);
    expect(find.byType(AppEmptyState), findsOneWidget);
    expect(find.text('No earnings yet'), findsOneWidget);
    expect(find.text('When a friend you invited charges coins, your commission appears here.'), findsOneWidget);
    expect(find.byIcon(Icons.group_add_outlined), findsOneWidget);
    expect(find.byType(ListView), findsNothing, reason: 'there is no list to draw');
  });

  testWidgets('and in Arabic, from the feature\'s own bundle', (tester) async {
    await openScreen(tester, lang: 'ar', words: translationsOf('ar'));
    await answered(tester);

    expect(find.text('لا توجد أرباح بعد'), findsOneWidget);
    expect(find.text('عندما يشحن أحد أصدقائك الذين دعوتهم كوينز، تظهر عمولتك هنا.'), findsOneWidget);
    expect(find.text('No earnings yet'), findsNothing, reason: 'the Arabic reader does not see the English key');
  });
}

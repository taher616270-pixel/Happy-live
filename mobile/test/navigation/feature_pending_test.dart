import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/core/ui/app_toast.dart';
import 'package:general/src/core/ui/feature_pending.dart';
import 'package:general/src/core/ui/panel_colors.dart';
import 'package:general/src/features/layout/view/nav_tab_shell.dart';

void main() {
  setUp(() {
    navTabs.clear();
    Places.clear();
    AppFeatures.reset();
    AppToast.resetForTest();
    PanelColors.resetForTest();
    PanelColors.noteTo = (_) {};
    PanelColors.install(const {
      'light': {'background': '#FFFFFF', 'text': '#000000'},
      'dark': {'background': '#000000', 'text': '#FFFFFF'},
    });
  });

  tearDown(() {
    navTabs.clear();
    Places.clear();
    AppFeatures.reset();
    AppToast.resetForTest();
    PanelColors.resetForTest();
  });

  NavTab tab({bool available = true}) => NavTab(
    id: 'rooms',
    order: 0,
    feature: 'voice_rooms',
    labelKey: 'Party',
    isAvailable: () => available,
    pageBuilder: (_) => const SizedBox(key: ValueKey('connected_page')),
    iconBuilder: (_, {required active}) => const SizedBox(),
  );

  test(
    'a server-disconnected tab stays visible and opens the pending page',
    () {
      navTabs.register(tab());
      AppFeatures.applyFromJson(const {
        'voice_rooms': {'enabled': false},
      });

      final visible = visibleNavTabs();

      expect(visible, hasLength(1));
      expect(visible.single.id, 'rooms');
      expect(
        visible.single.pageBuilder(_UnusedContext()),
        isA<FeaturePendingPage>(),
      );
      expect(visible.single.onEntered, isNull);
    },
  );

  test(
    'a tab whose own server switch is off opens the pending page in the shell',
    () {
      navTabs.register(tab(available: false));
      final shell = NavTabShell();

      final selected = shell.start('rooms');

      expect(selected.id, 'rooms');
      expect(selected.pageBuilder(_UnusedContext()), isA<FeaturePendingPage>());
    },
  );

  test('a connected tab keeps its real page', () {
    navTabs.register(tab());
    AppFeatures.applyFromJson(const {
      'voice_rooms': {'enabled': true},
    });

    final page = visibleNavTabs().single.pageBuilder(_UnusedContext());

    expect(page, isA<SizedBox>());
    expect(page.key, const ValueKey('connected_page'));
  });

  testWidgets('an unconnected shared button shows the pending message', (
    tester,
  ) async {
    await tester.pumpWidget(
      ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) => MaterialApp(
          home: Scaffold(
            body: Builder(
              builder: (context) => TextButton(
                onPressed: () =>
                    Places.call('missing.feature', {'context': context}),
                child: const Text('Open feature'),
              ),
            ),
          ),
        ),
      ),
    );

    await tester.tap(find.text('Open feature'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 200));

    expect(find.text('جاري تفعيل الميزة'), findsOneWidget);
  });

  test('the unconnected-feature message is the requested Arabic text', () {
    expect(StringManager.featurePending, 'جاري تفعيل الميزة');
  });
}

class _UnusedContext extends BuildContext {
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

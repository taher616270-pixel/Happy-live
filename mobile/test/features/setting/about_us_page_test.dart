import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/setting/presentation/about_us/view/about_us_page.dart';
import 'package:package_info_plus/package_info_plus.dart';

/// The name under the logo is the app's live name: the title the admin sets in the panel ("application titles") once the
/// server's settings have arrived, never the constant the build was compiled with (`StringManager.appName`, "App").
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory hiveDir;
  late String nameBefore;

  setUpAll(() async {
    hiveDir = await Directory.systemTemp.createTemp('appgo_about_us_test');
    Hive.init('${hiveDir.path}/hive');
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // left for the OS temp cleanup
    }
  });

  setUp(() {
    nameBefore = ConstantsManager.appDisplayName;
    PackageInfo.setMockInitialValues(
      appName: 'Native label',
      packageName: 'com.example.app',
      version: '1.2.3',
      buildNumber: '4',
      buildSignature: '',
    );
  });

  tearDown(() {
    ConstantsManager.appDisplayName = nameBefore;
    RemoteAppConfig.panelTitleApplied = false;
  });

  Future<void> open(WidgetTester tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(390, 844),
      builder: (_, __) => MaterialApp(theme: LightTheme.theme, home: const AboutUsPage()),
    ));
    await tester.pump(const Duration(seconds: 1));
  }

  testWidgets('the app name is the title the panel gave, not the name the build was compiled with', (tester) async {
    expect(StringManager.appName, isNot('Aurora Chat'));

    await tester.runAsync(() async => RemoteAppConfig.applyFromSettings({'app_title_en': 'Aurora Chat', 'app_title_ar': 'أورورا'}));
    await open(tester);

    expect(find.text(ConstantsManager.appDisplayName), findsOneWidget);
    expect(find.text('Aurora Chat'), findsOneWidget);
    expect(find.text(StringManager.appName), findsNothing);
  });

  testWidgets('without a panel title it shows the native label the app learned at start', (tester) async {
    ConstantsManager.appDisplayName = 'Native label';
    await open(tester);

    expect(find.text('Native label'), findsOneWidget);
    expect(find.text(StringManager.appName), findsNothing);
  });
}

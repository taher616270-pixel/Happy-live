import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/widgets/nav_bar_icon.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/layout/presentation/menu/third_card_body.dart';
import 'package:general/src/features/layout/view/base_nav_tabs.dart';

class _A implements FetchMyDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _B implements FetchUserDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

Widget _app(Widget child) => ScreenUtilInit(designSize: const Size(375, 812), builder: (_, __) => MaterialApp(home: child));

String? _asset(Image i) => i.image is AssetImage ? (i.image as AssetImage).assetName : null;

void main() {
  testWidgets('the profile tab draws the bundled picture, untinted, and dims it when not selected', (tester) async {
    Future<Image> pump(bool active) async {
      await tester.pumpWidget(_app(Builder(builder: (c) => profileNavTab.iconBuilder(c, active: active))));
      return tester.widget<Image>(find.byType(Image));
    }

    final on = await pump(true);
    expect(_asset(on), 'lib/src/features/layout/assets/icons/profile.webp');
    expect(on.color, isNull);
    expect(find.byIcon(Icons.person_rounded), findsNothing);
    expect(tester.widget<Opacity>(find.byType(Opacity)).opacity, 1.0);
    await pump(false);
    expect(tester.widget<Opacity>(find.byType(Opacity)).opacity, NavBarIcon.fixedUnselectedOpacity);
  });

  testWidgets('the settings entry draws the bundled picture instead of the glyph', (tester) async {
    GetIt.instance.registerSingleton<FetchUserDataBloc>(FetchUserDataBloc(_A(), _B()));
    addTearDown(GetIt.instance.reset);
    await tester.pumpWidget(_app(const Scaffold(body: ThirdCardBody())));
    await tester.pump();
    expect(find.byIcon(Icons.settings), findsNothing);
    final img = tester.widgetList<Image>(find.byType(Image)).singleWhere((i) => _asset(i) == 'lib/src/features/setting/assets/icons/settings.webp');
    expect(img.color, isNull);
    expect(img.colorBlendMode, isNull);
    expect(img.width, isNotNull);
    expect(img.width, img.height);
    expect(img.fit, BoxFit.contain);
  });
}

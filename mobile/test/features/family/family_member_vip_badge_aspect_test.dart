// The VIP plate of a family member is drawn from a height and the shape the server sent (`vip_aspect`, width / height): fitted, never
// stretched, never from a fixed width (it was always 30 x 15). The row is read by the real model from the shape of the server's answer
// (`MembersUserResource`: `vip_level`, `vip_level_img`, `vip_aspect`), left to right and right to left. A member with no worn icon draws no plate.
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/data/model/family_member_model.dart';
import 'package:general/src/features/family/presentation/family_member/view/widgets/family_member.dart';
import 'package:general/src/features/vip/presentation/view/components/vip_badge.dart';

const _plate = 'https://example.test/vip.png';

/// A member as `Modules/Family/Http/Resources/V1/MembersUserResource` answers it.
FamilyMember _member({Object? aspect, String img = _plate, int level = 3, bool withKeys = true}) {
  final json = <String, dynamic>{
    'id': 7,
    'name': 'Omar',
    'family_id': '5',
    'family_status': 0,
    'is_family_admin': false,
    'vip_level': level,
    'profile': {'age': 24, 'gender': 1, 'image': ''},
    if (withKeys) 'vip_level_img': img,
    if (withKeys) 'vip_aspect': aspect,
  };
  return FamilyMember(memebr: MemberFamilyDataModel.fromJson(json), index: 2);
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory hiveDir;

  setUpAll(() async {
    final loader = FontLoader('AppFont');
    for (final w in ['Regular', 'Medium', 'Bold']) {
      final f = File('assets/fonts/app/NotoSans-$w.ttf');
      loader.addFont(Future.value(ByteData.view(f.readAsBytesSync().buffer)));
    }
    await loader.load();
    hiveDir = Directory.systemTemp.createTempSync('family_vip_aspect_hive_');
    Hive.init(hiveDir.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'en');
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // The temp folder is the OS's to clean.
    }
  });

  setUp(() {
    Places.clear();
    Places.register('vip.badge', vipBadgeEntry);
  });

  Future<void> pump(WidgetTester tester, Widget body, {bool rtl = false}) async {
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      ScreenUtilInit(
        designSize: const Size(360, 800),
        builder: (_, __) => AppLook(
          builder: (context, l) => MaterialApp(
            debugShowCheckedModeBanner: false,
            theme: l.theme,
            builder: (ctx, w) => Directionality(textDirection: rtl ? TextDirection.rtl : TextDirection.ltr, child: w!),
            home: Scaffold(body: SingleChildScrollView(child: body)),
          ),
        ),
      ),
    );
    await tester.pump(const Duration(milliseconds: 200));
  }

  Future<void> letGo(WidgetTester tester) async {
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 3));
  }

  const height = 15.0;
  final shapes = <(String, Object?, double)>[
    ('wide 4:1', 4.0, 4),
    ('square', 1.0, 1),
    ('a number sent as text', '2.5', 2.5),
    ('none told', null, 3),
    ('a zero is none told', 0, 3),
  ];

  for (final rtl in [false, true]) {
    for (final (name, aspect, expected) in shapes) {
      final where = '$name${rtl ? ', right to left' : ''}';
      testWidgets('the plate of a member is height x aspect: $where', (tester) async {
        await pump(tester, _member(aspect: aspect), rtl: rtl);

        expect(tester.takeException(), isNull, reason: 'draws without overflow');
        final badge = find.byType(VipBadge);
        expect(badge, findsOneWidget);
        expect(tester.widget<VipBadge>(badge).width, isNull, reason: 'sends no fixed width');
        expect(tester.widget<VipBadge>(badge).image, _plate, reason: 'draws the icon the user wears');
        final image = find.descendant(of: badge, matching: find.byType(ImageViewWidget));
        expect(tester.widget<ImageViewWidget>(image).boxFit, BoxFit.contain, reason: 'fitted, never stretched');
        final size = tester.getSize(badge);
        expect(size.height, closeTo(height, 0.01));
        expect(size.width, closeTo(height * expected, 0.01), reason: 'the plate is not stretched');
        await letGo(tester);
      });
    }
  }

  testWidgets('a member who wears no icon draws no plate (and a server without the store sends no keys)', (tester) async {
    await pump(tester, _member(img: ''));
    expect(find.byType(VipBadge), findsNothing);
    await letGo(tester);

    await pump(tester, _member(withKeys: false));
    expect(find.byType(VipBadge), findsNothing);
    await letGo(tester);
  });
}

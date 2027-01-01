// The VIP identity door: what VipModule registers for the identity row, the one call it makes (GET vip/identity, user_ids[]), the batches it reads in,
// and the badge fitted by its height (never stretched).
import 'package:dio/dio.dart';
import 'package:dartz/dartz.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/vip/presentation/view/components/vip_badge.dart';
import 'package:general/src/features/vip/vip_module.dart';
import 'package:get_it/get_it.dart';

class _RecordingApi implements ApiClient {
  final paths = <String>[];
  final queries = <Map<String, dynamic>?>[];

  @override
  dynamic noSuchMethod(Invocation invocation) {
    if (invocation.memberName == #get) {
      paths.add(invocation.positionalArguments.first as String);
      queries.add(invocation.namedArguments[#queryParameters] as Map<String, dynamic>?);
      final ids = (invocation.namedArguments[#queryParameters]['user_ids[]'] as List).cast<String>();
      return Future.value(Right<NetworkExceptions, Response<dynamic>>(Response(
        requestOptions: RequestOptions(path: ''),
        data: {'data': {for (final id in ids) id: {'vip_img': '', 'vip_aspect': null}}},
      )));
    }
    return super.noSuchMethod(invocation);
  }
}

void _clear() {
  identityMarks.clear();
  identityDataSources.clear();
  IdentityDirectory.instance.reset();
  animatedAssetRenderers.clear();
  Places.clear();
}

void main() {
  late GetIt di;
  late _RecordingApi api;

  setUp(() {
    _clear();
    api = _RecordingApi();
    di = GetIt.asNewInstance()..registerSingleton<ApiClient>(api);
    VipModule().registerDependencies(di);
  });
  tearDown(_clear);

  test('VipModule registers its source in identityDataSources and its mark in identityMarks', () {
    expect(identityDataSources.visible().map((e) => e.id), contains('vip'));
    expect(identityMarks.visible().map((e) => e.id), contains('vip'));
    expect(identityDataSources.visible().firstWhere((e) => e.id == 'vip').maxBatch, 50);
  });

  test('the source reads vip/identity with user_ids[] through the ApiClient', () async {
    final source = identityDataSources.visible().firstWhere((e) => e.id == 'vip');
    final out = await source.load(['7', '8']);
    expect(api.paths.single, endsWith('/vip/identity'));
    expect(api.queries.single, {'user_ids[]': ['7', '8']});
    expect(out.keys, ['7', '8']);
  });

  testWidgets('120 rows on screen are read in 50, 50 and 20', (tester) async {
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        home: Scaffold(
          body: SingleChildScrollView(
            child: Wrap(children: [
              for (var i = 1; i <= 120; i++) IdentityRow(subject: IdentitySubject(userId: '$i', publicId: '9'), alignment: WrapAlignment.start),
            ]),
          ),
        ),
      ),
    ));
    await tester.pump(const Duration(milliseconds: 100));
    await tester.pump();
    final sizes = api.queries.map((q) => (q!['user_ids[]'] as List).length).toList();
    expect(sizes, [50, 50, 20]);
  });

  group('VipBadge', () {
    Future<ImageViewWidget> draw(WidgetTester tester, VipBadge badge) async {
      late ImageViewWidget built;
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => Builder(builder: (context) {
          built = badge.build(context) as ImageViewWidget;
          return const SizedBox();
        }),
      ));
      return built;
    }

    testWidgets('hands ImageViewWidget BoxFit.contain, and the width follows the height and the shape (3:1 when not told)', (tester) async {
      final plain = await draw(tester, const VipBadge(image: 'v.png', height: 15));
      expect(plain.boxFit, BoxFit.contain);
      expect(plain.width! / plain.height!, closeTo(3, 0.001));
      final shaped = await draw(tester, const VipBadge(image: 'v.png', height: 15, aspect: 2));
      expect(shaped.width, 30);
      expect(shaped.height, 15);
    });

    testWidgets('a caller that sends a fixed width and a height gets no empty edges (the width is worked out)', (tester) async {
      final w = await draw(tester, const VipBadge(image: 'v.png', width: 30, height: 15));
      expect(w.width, 45);
    });

    testWidgets('the place passes the aspect through', (tester) async {
      late Widget made;
      await tester.pumpWidget(Builder(builder: (c) {
        made = vipBadgeEntry.get<PlaceWidgetBuilder>('builder')!(c, {'image': 'v.png', 'height': 20, 'aspect': 2.5});
        return const SizedBox();
      }));
      expect((made as VipBadge).aspect, 2.5);
    });
  });
}

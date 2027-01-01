// The VIP badge of the identity row: animated, in its own shape (never stretched), first before the levels, and nothing without a VIP.
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/vip/vip_identity_mark.dart';

IdentitySubject _subject(Map<String, Object?>? vip) => IdentitySubject(
      userId: '12',
      publicId: '222',
      flagIso: 'EG',
      age: 31,
      gender: 1,
      extras: UserExtras(vip == null ? const {} : {'vip': vip}),
    );

Widget _host(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        home: Scaffold(body: Align(alignment: Alignment.topLeft, child: SizedBox(width: 2000, child: child))),
      ),
    );

void _clear() {
  identityChips.clear();
  identityMarks.clear();
  identityDataSources.clear();
  IdentityDirectory.instance.reset();
  animatedAssetRenderers.clear();
  Places.clear();
}

final _requests = <AnimatedAssetRequest>[];

void main() {
  setUp(() {
    _clear();
    _requests.clear();
    animatedAssetRenderers.register(AnimatedAssetRenderer(
      id: 'rec',
      kind: 'rec',
      matches: (_) => true,
      build: (c, r) {
        _requests.add(r);
        return SizedBox(key: const ValueKey('anim'), width: r.width, height: r.height);
      },
    ));
    identityMarks.register(vipIdentityMarkEntry);
    identityMarks.register(IdentityMarkEntry(id: 'levels', order: 10, builder: (c, s, st) => [const SizedBox(key: ValueKey('lv'), width: 10, height: 10)]));
  });
  tearDown(_clear);

  const vip = {'vip_img': 'v/b.png', 'vip_anim': 'v/b.svga', 'vip_anim_type': 'svga', 'vip_aspect': 2.5};

  testWidgets('the animated badge is drawn in the shape the server sent, fitted, not stretched, and pauses off screen', (tester) async {
    await tester.pumpWidget(_host(IdentityRow(subject: _subject(vip), alignment: WrapAlignment.start)));
    final box = tester.getSize(find.byKey(const ValueKey('identity_mark_vip_0')));
    expect(box.width / box.height, closeTo(2.5, 0.01), reason: 'the box has the badge shape, not the plate 35x16');
    final r = _requests.single;
    expect(r.url, 'v/b.svga');
    expect(r.type, 'svga');
    expect(r.pauseWhenHidden, isTrue, reason: 'the animation stops off screen');
    expect(r.fit, BoxFit.contain, reason: 'never BoxFit.fill');
    expect(r.width! / r.height!, closeTo(2.5, 0.01), reason: 'the player gets the same shape as the box');
  });

  testWidgets('with no animation the still picture is handed contained, in a box of the badge shape (the builder, no image cache in a test)', (tester) async {
    late List<Widget> built;
    await tester.pumpWidget(Builder(builder: (context) {
      built = vipIdentityMarkEntry.builder(
        context,
        _subject(const {'vip_img': 'v/b.png', 'vip_aspect': 2.0}),
        const IdentityMarkStyle(height: 22, dense: false, onPhoto: false),
      )!;
      return const SizedBox();
    }));
    final box = built.single as IdentityMarkBox;
    expect(box.aspect, 2.0);
    final sized = box.child as SizedBox;
    expect(sized.width! / sized.height!, closeTo(2.0, 0.001));
    final image = sized.child as ImageViewWidget;
    expect(image.url, 'v/b.png');
    expect(image.boxFit, BoxFit.contain);
  });

  testWidgets('a badge whose shape the server did not send gets the 3:1 box, still not stretched', (tester) async {
    await tester.pumpWidget(_host(IdentityRow(subject: _subject(const {'vip_img': 'v/b.png', 'vip_anim': 'v/b.svga'}), alignment: WrapAlignment.start)));
    final box = tester.getSize(find.byKey(const ValueKey('identity_mark_vip_0')));
    expect(box.width / box.height, closeTo(3, 0.01));
  });

  testWidgets('the VIP badge is the first mark: before the levels', (tester) async {
    await tester.pumpWidget(_host(IdentityRow(subject: _subject(vip), alignment: WrapAlignment.start)));
    final v = tester.getTopLeft(find.byKey(const ValueKey('identity_mark_vip_0'))).dx;
    final l = tester.getTopLeft(find.byKey(const ValueKey('lv'))).dx;
    final age = tester.getTopLeft(find.byKey(const ValueKey('identity_age_gender'))).dx;
    expect(age < v && v < l, isTrue, reason: 'age $age, vip $v, levels $l');
  });

  testWidgets('no VIP (no block, an empty block): no badge, no gap, the levels stay', (tester) async {
    for (final s in [_subject(null), _subject(const {'vip_img': '', 'colored_name': ''})]) {
      await tester.pumpWidget(_host(IdentityRow(subject: s, alignment: WrapAlignment.start)));
      expect(find.byKey(const ValueKey('identity_mark_vip_0')), findsNothing);
      expect(find.byKey(const ValueKey('lv')), findsOneWidget);
    }
  });

  group('the comments: one read for the rows on screen (GET vip/identity)', () {
    final fetched = <List<String>>[];

    Future<Object?> fakeServer(List<String> ids) async {
      fetched.add(ids);
      return {
        'data': {
          for (final id in ids)
            id: int.parse(id).isEven
                ? {'vip_img': 'v/$id.png', 'vip_anim': 'v/$id.svga', 'vip_anim_type': 'svga', 'vip_aspect': 2.0}
                : {'vip_img': '', 'vip_anim': '', 'vip_anim_type': '', 'vip_aspect': null},
        },
      };
    }

    setUp(() {
      fetched.clear();
      identityDataSources.register(vipIdentityDataSource(fakeServer));
    });

    Future<void> draw(WidgetTester tester, int n) async {
      await tester.pumpWidget(_host(Wrap(children: [
        for (var i = 1; i <= n; i++) IdentityRow(subject: IdentitySubject(userId: '$i', publicId: '9'), alignment: WrapAlignment.start),
      ])));
      await tester.pump(const Duration(milliseconds: 100));
      await tester.pump();
    }

    testWidgets('2 rows and 50 rows are each one call; the badge is drawn from the source for who has a VIP only', (tester) async {
      await draw(tester, 2);
      expect(fetched.length, 1);
      expect(fetched.single.toSet(), {'1', '2'});
      expect(find.byKey(const ValueKey('identity_mark_vip_0')), findsOneWidget, reason: 'user 2 has one, user 1 has none');
      expect(_requests.single.url, 'v/2.svga');

      fetched.clear();
      IdentityDirectory.instance.reset();
      await draw(tester, 50);
      expect(fetched.length, 1, reason: 'fifty people, one call');
      expect(fetched.single.length, 50);
      expect(find.byKey(const ValueKey('identity_mark_vip_0')), findsNWidgets(25));
    });

    testWidgets('what the source brought wins over the user extras', (tester) async {
      await tester.pumpWidget(_host(IdentityRow(
        subject: IdentitySubject(userId: '4', publicId: '9', extras: const UserExtras({'vip': {'vip_img': 'old.png', 'vip_anim': 'old.svga'}})),
        alignment: WrapAlignment.start,
      )));
      await tester.pump(const Duration(milliseconds: 100));
      await tester.pump();
      expect(_requests.last.url, 'v/4.svga');
    });

    test('a failed read gives nothing and the rows keep their extras', () async {
      final source = vipIdentityDataSource((ids) async => null);
      expect(await source.load(['1']), isEmpty);
    });
  });
}

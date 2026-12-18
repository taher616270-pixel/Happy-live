import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:shimmer/shimmer.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The kit pieces of the moments feed: AppHighlightedText, AppHeartBurst, AppPillAction, AppComposerPrompt, AppTrendCard,
/// AppHorizontalStrip, AppStatusStrip, AppFeedPostCard and the post / trend / status shapes of AppSkeleton.
Widget _avatar([double size = 40]) => SizedBox(width: size, height: size, child: DecoratedBox(decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.accent)));

Widget _post({
  String? body = 'Good morning everyone, the weather is lovely today',
  String? highlight,
  VoidCallback? onLike,
  VoidCallback? onDoubleTap,
  bool liked = false,
  Widget? follow,
  String? firstName = 'Mona Hassan',
  String? firstText = 'Good morning, beautiful shot, keep it up and keep it going for a long long time',
}) =>
    AppFeedPostCard(
      publisherName: 'Ahmed Samir',
      publisherAvatar: _avatar(),
      time: '5 min ago',
      headerAction: follow,
      trailing: const Icon(Icons.more_horiz),
      body: body,
      highlight: highlight,
      media: const ColoredBox(color: Color(0xFFE0A070)),
      mediaAspectRatio: 1,
      onDoubleTapLike: onDoubleTap,
      liked: liked,
      likeLabel: '129',
      onLike: onLike,
      commentLabel: '14',
      onComment: () {},
      onShare: () {},
      viewsLabel: '2.4K',
      firstCommentName: firstName,
      firstCommentText: firstText,
      allCommentsLabel: 'View all comments (14)',
    );

Finder _svg(String file) => find.byWidgetPredicate((w) => w is AppSvgIcon && w.icon.stem == file);

void _tw(String name, Future<void> Function(WidgetTester tester) body) {
  testWidgets(name, (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await body(tester);
  });
}

void main() {
  group('AppHighlightedText', () {
    _tw('marks every match in any case, leaves the rest plain', (tester) async {
      await tester.pumpWidget(kitHost(const AppHighlightedText('Morning, good MORNING all', query: 'morning')));
      final spans = tester.widget<Text>(find.byType(Text)).textSpan!.toPlainText();
      expect(spans, 'Morning, good MORNING all');
      final root = tester.widget<Text>(find.byType(Text)).textSpan! as TextSpan;
      final marked = root.children!.cast<TextSpan>().where((s) => s.style?.backgroundColor != null).map((s) => s.text).toList();
      expect(marked, ['Morning', 'MORNING']);
    });

    _tw('an empty query and a query with no match draw plain text', (tester) async {
      for (final q in [null, '', '   ', 'zzz']) {
        await tester.pumpWidget(kitHost(AppHighlightedText('hello world', query: q)));
        final root = tester.widget<Text>(find.byType(Text)).textSpan! as TextSpan;
        expect(root.children!.cast<TextSpan>().where((s) => s.style?.backgroundColor != null), isEmpty, reason: 'query: $q');
      }
    });

    _tw('Arabic words are marked and the plain text is unchanged', (tester) async {
      await tester.pumpWidget(kitHost(const AppHighlightedText('صباح الخير يا جماعة، صباح النور', query: 'صباح'), dir: TextDirection.rtl));
      final root = tester.widget<Text>(find.byType(Text)).textSpan! as TextSpan;
      expect(root.toPlainText(), 'صباح الخير يا جماعة، صباح النور');
      expect(root.children!.cast<TextSpan>().where((s) => s.style?.backgroundColor != null), hasLength(2));
    });

    forEveryIdentity('the ink on the mark reads', (tester, identity, look) async {
      await tester.pumpWidget(kitHost(const AppHighlightedText('a b', query: 'a')));
      final root = tester.widget<Text>(find.byType(Text)).textSpan! as TextSpan;
      final mark = root.children!.cast<TextSpan>().firstWhere((s) => s.style?.backgroundColor != null).style!;
      final under = Color.alphaBlend(mark.backgroundColor!, AppRole.surface);
      expect(contrast(mark.color!, under), greaterThanOrEqualTo(4.5), reason: '$identity $look');
    });
  });

  group('AppHeartBurst', () {
    _tw('a double tap calls back once and pops the heart, which then goes away; a single tap does neither', (tester) async {
      int n = 0;
      await tester.pumpWidget(kitHost(AppHeartBurst(onDoubleTap: () => n++, child: const SizedBox(width: 200, height: 200))));
      await tester.tap(find.byType(AppHeartBurst));
      await tester.pump(const Duration(milliseconds: 400));
      expect(n, 0);
      expect(find.byKey(const ValueKey('heart_burst')), findsNothing);
      await tester.tap(find.byType(AppHeartBurst));
      await tester.pump(const Duration(milliseconds: 50));
      await tester.tap(find.byType(AppHeartBurst));
      await tester.pump(const Duration(milliseconds: 100));
      expect(n, 1);
      expect(find.byKey(const ValueKey('heart_burst')), findsOneWidget);
      await tester.pump(const Duration(seconds: 2));
      expect(find.byKey(const ValueKey('heart_burst')), findsNothing);
    });

    _tw('with animations off the callback still runs and no heart is drawn', (tester) async {
      int n = 0;
      await tester.pumpWidget(
        MediaQuery(
          data: const MediaQueryData(disableAnimations: true),
          child: kitHost(AppHeartBurst(onDoubleTap: () => n++, child: const SizedBox(width: 200, height: 200))),
        ),
      );
      await tester.tap(find.byType(AppHeartBurst));
      await tester.pump(const Duration(milliseconds: 50));
      await tester.tap(find.byType(AppHeartBurst));
      await tester.pump(const Duration(milliseconds: 100));
      expect(n, 1);
      expect(find.byKey(const ValueKey('heart_burst')), findsNothing);
    });

    _tw('the heart is white (onDark), not the like colour', (tester) async {
      final key = GlobalKey<AppHeartBurstState>();
      await tester.pumpWidget(kitHost(AppHeartBurst(key: key, child: const SizedBox(width: 200, height: 200))));
      key.currentState!.play();
      await tester.pump(const Duration(milliseconds: 200));
      final colors = tester.widgetList<AppSvgIcon>(find.descendant(of: find.byKey(const ValueKey('heart_burst')), matching: find.byType(AppSvgIcon))).map((i) => i.color).toList();
      expect(colors, contains(AppRole.onDark));
      expect(AppRole.onDark.toARGB32() & 0xFFFFFF, 0xFFFFFF, reason: 'white on the default identity');
      expect(colors, isNot(contains(AppRole.danger)));
      await tester.pump(const Duration(seconds: 2));
    });
  });

  group('AppPillAction', () {
    _tw('30 tall pill inside a 44 tap area, taps call back', (tester) async {
      int n = 0;
      await tester.pumpWidget(kitHost(Center(child: AppPillAction(label: 'Follow', onTap: () => n++))));
      expect(tester.getSize(find.byKey(const ValueKey('pill_action'))).height, closeTo(44, 0.6));
      final pill = tester.getSize(find.descendant(of: find.byKey(const ValueKey('pill_action')), matching: find.byType(Container)).first);
      expect(pill.height, closeTo(30, 0.6));
      await tester.tapAt(tester.getTopLeft(find.byKey(const ValueKey('pill_action'))) + const Offset(2, 2));
      expect(n, 1);
    });

    forEveryIdentity('the label reads on the card, followed or not', (tester, identity, look) async {
      await tester.pumpWidget(kitHost(Column(children: [
        Container(color: AppRole.surface, child: const AppPillAction(label: 'Follow')),
        Container(color: AppRole.surface, child: const AppPillAction(label: 'Done', done: true)),
      ])));
      final follow = tester.widget<Text>(find.text('Follow'));
      expect(contrast(follow.style!.color!, AppRole.surface), greaterThanOrEqualTo(4.5), reason: '$identity $look: follow');
      final done = tester.widget<Text>(find.text('Done'));
      expect(contrast(done.style!.color!, AppRole.surfaceSunken), greaterThanOrEqualTo(4.5), reason: '$identity $look: done');
    });

    _tw('followed looks different from not followed', (tester) async {
      await tester.pumpWidget(kitHost(const Column(children: [AppPillAction(label: 'a'), AppPillAction(label: 'b', done: true)])));
      final a = tester.widget<Container>(find.descendant(of: find.byType(AppPillAction).first, matching: find.byType(Container)).first).decoration! as BoxDecoration;
      final b = tester.widget<Container>(find.descendant(of: find.byType(AppPillAction).last, matching: find.byType(Container)).first).decoration! as BoxDecoration;
      expect(a.color, isNull);
      expect(b.color, AppRole.surfaceSunken);
    });
  });

  group('AppComposerPrompt', () {
    _tw('the pill opens the composer, the icon calls its own action, or the composer when it has none', (tester) async {
      int pill = 0, action = 0;
      await tester.pumpWidget(kitHost(AppComposerPrompt(avatar: _avatar(), hint: 'What is on your mind?', onTap: () => pill++, onAction: () => action++)));
      await tester.tap(find.byKey(const ValueKey('composer_prompt_pill')));
      expect((pill, action), (1, 0));
      await tester.tap(find.byKey(const ValueKey('composer_prompt_action')));
      expect((pill, action), (1, 1));
      await tester.pumpWidget(kitHost(AppComposerPrompt(avatar: _avatar(), hint: 'What is on your mind?', onTap: () => pill++)));
      await tester.tap(find.byKey(const ValueKey('composer_prompt_action')));
      expect(pill, 2);
    });

    _tw('a long hint is cut to one line and does not overflow, in Arabic too', (tester) async {
      await tester.pumpWidget(kitHost(AppComposerPrompt(avatar: _avatar(), hint: 'بتفكر في إيه؟ ' * 12), dir: TextDirection.rtl));
      expect(tester.takeException(), isNull);
      expect(tester.getSize(find.byKey(const ValueKey('composer_prompt_pill'))).height, closeTo(40, 0.6));
    });

    forEveryIdentity('the hint reads on its pill and the icon reads on the card', (tester, identity, look) async {
      await tester.pumpWidget(kitHost(AppComposerPrompt(avatar: _avatar(), hint: 'hint')));
      final hint = tester.widget<Text>(find.text('hint'));
      expect(contrast(hint.style!.color!, AppRole.surfaceSunken), greaterThanOrEqualTo(4.5), reason: '$identity $look');
      final icon = tester.widget<AppSvgIcon>(_svg('image'));
      expect(contrast(icon.color!, AppRole.surface), greaterThanOrEqualTo(3), reason: '$identity $look');
    });
  });

  group('AppTrendCard', () {
    _tw('is 112 x 150 and a tap calls back', (tester) async {
      int n = 0;
      await tester.pumpWidget(kitHost(Center(child: AppTrendCard(image: const SizedBox(), label: '1.2K', onTap: () => n++))));
      final s = tester.getSize(find.byKey(const ValueKey('trend_card')));
      expect(s.width, closeTo(112, 0.6));
      expect(s.height, closeTo(150, 0.6));
      await tester.tap(find.byKey(const ValueKey('trend_card')));
      expect(n, 1);
    });

    forEveryIdentity('the label is white and reads on the fade over the whitest picture', (tester, identity, look) async {
      await tester.pumpWidget(kitHost(const Center(child: AppTrendCard(image: ColoredBox(color: Color(0xFFFFFFFF)), label: '1.2K'))));
      final label = tester.widget<Text>(find.text('1.2K'));
      expect(label.style!.color, AppRole.onDark);
      final fade = AppRole.shadow(0.7);
      final under = Color.alphaBlend(fade, const Color(0xFFFFFFFF));
      expect(contrast(label.style!.color!, under), greaterThanOrEqualTo(4.5), reason: '$identity $look');
    });
  });

  group('AppHorizontalStrip', () {
    _tw('draws the heading and scrolls its items sideways', (tester) async {
      await tester.pumpWidget(kitHost(AppHorizontalStrip(
        title: 'Trending',
        subtitle: 'last 48 hours',
        leading: const AppSvgIcon(AppSvg.flame),
        height: 150,
        itemCount: 10,
        itemBuilder: (_, i) => SizedBox(width: 112, child: Text('item$i')),
      )));
      expect(find.text('Trending'), findsOneWidget);
      expect(find.text('last 48 hours'), findsOneWidget);
      expect(find.text('item9'), findsNothing);
      await tester.drag(find.byType(ListView), const Offset(-900, 0));
      await tester.pump();
      expect(find.text('item9'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    _tw('goes with the direction: the first item starts at the right in Arabic', (tester) async {
      Widget strip() => AppHorizontalStrip(height: 40, itemCount: 3, itemBuilder: (_, i) => SizedBox(width: 50, child: Text('i$i')));
      await tester.pumpWidget(kitHost(strip()));
      expect(tester.getTopLeft(find.text('i0')).dx, lessThan(tester.getTopLeft(find.text('i1')).dx));
      await tester.pumpWidget(kitHost(strip(), dir: TextDirection.rtl));
      expect(tester.getTopLeft(find.text('i0')).dx, greaterThan(tester.getTopLeft(find.text('i1')).dx));
    });

    _tw('without a title it draws no heading', (tester) async {
      await tester.pumpWidget(kitHost(AppHorizontalStrip(height: 40, itemCount: 1, itemBuilder: (_, __) => const Text('x'))));
      expect(tester.getTopLeft(find.byType(ListView)).dy, tester.getTopLeft(find.byKey(const ValueKey('horizontal_strip'))).dy);
    });
  });

  group('AppStatusStrip', () {
    List<AppStatusItem> items(List<int> taps) => [
          AppStatusItem(avatar: _avatar(52), name: 'My status', canAdd: true, onTap: () => taps.add(0)),
          AppStatusItem(avatar: _avatar(52), name: 'Noura', state: AppRingState.unseen, onTap: () => taps.add(1)),
          AppStatusItem(avatar: _avatar(52), name: 'Karim', state: AppRingState.seen, onTap: () => taps.add(2)),
        ];

    _tw('one card size for every state, the plus mark only on "mine", and taps reach the right item', (tester) async {
      final taps = <int>[];
      await tester.pumpWidget(kitHost(AppStatusStrip(items: items(taps))));
      expect(find.byKey(const ValueKey('status_add_mark')), findsOneWidget);
      final sizes = tester.widgetList(find.byKey(const ValueKey('status_item'))).map((w) => tester.getSize(find.byWidget(w))).toSet();
      expect(sizes, hasLength(1));
      expect(sizes.single.width, closeTo(AppStatusCard.width.w, 0.6));
      expect(sizes.single.height, closeTo(AppStatusCard.height.h, 0.6));
      await tester.tap(find.text('Noura'));
      await tester.tap(find.text('My status'));
      expect(taps, [1, 0]);
      expect(tester.takeException(), isNull);
    });

    _tw('the edge: thick accent when new, thin grey when watched, none without a status, inside the same box', (tester) async {
      await tester.pumpWidget(kitHost(AppStatusStrip(items: items([]))));
      final edges = find.byKey(const ValueKey('status_edge'));
      expect(edges, findsNWidgets(2));
      final widths = [for (final e in tester.widgetList<DecoratedBox>(edges)) ((e.decoration as BoxDecoration).border! as Border).top.width];
      expect(widths, [AppRing.stroke.w, AppRing.seenStroke.w]);
      expect(find.byKey(const ValueKey('status_seen_veil')), findsNothing, reason: 'no cover, nothing to quiet');
    });

    _tw('the cover fills the card and the owner picture and name sit over it', (tester) async {
      await tester.pumpWidget(kitHost(AppStatusStrip(items: [
        AppStatusItem(cover: const SizedBox(key: ValueKey('cover')), avatar: _avatar(28), name: 'Noura', state: AppRingState.seen),
      ])));
      expect(tester.getSize(find.byKey(const ValueKey('cover'))), tester.getSize(find.byKey(const ValueKey('status_item'))));
      expect(find.byKey(const ValueKey('status_seen_veil')), findsOneWidget);
      expect(tester.getTopLeft(find.text('Noura')).dy, greaterThan(tester.getTopLeft(find.byKey(const ValueKey('status_item'))).dy));
    });

    _tw('a long name is cut to two lines, in Arabic too', (tester) async {
      await tester.pumpWidget(kitHost(AppStatusStrip(items: [AppStatusItem(avatar: _avatar(28), name: 'اسم طويل جدا جدا جدا جدا جدا جدا جدا جدا جدا جدا', state: AppRingState.unseen)]), dir: TextDirection.rtl));
      expect(tester.takeException(), isNull);
      expect(tester.getSize(find.byKey(const ValueKey('status_item'))).width, closeTo(AppStatusCard.width.w, 0.6));
    });

    forEveryIdentity('the add mark reads: the plus on the accent', (tester, identity, look) async {
      await tester.pumpWidget(kitHost(AppStatusStrip(items: items([]))));
      final plus = tester.widget<AppSvgIcon>(find.descendant(of: find.byKey(const ValueKey('status_add_mark')), matching: find.byType(AppSvgIcon)));
      expect(contrast(plus.color!, AppRole.accent), greaterThanOrEqualTo(3), reason: '$identity $look');
    });
  });

  group('AppFeedPostCard', () {
    _tw('a double tap on the picture likes once and the heart pops; the like button is a separate tap', (tester) async {
      int likes = 0, taps = 0;
      await tester.pumpWidget(kitHost(SingleChildScrollView(child: _post(onDoubleTap: () => likes++, onLike: () => taps++))));
      await tester.tap(find.byKey(const ValueKey('feed_post_media')));
      await tester.pump(const Duration(milliseconds: 50));
      await tester.tap(find.byKey(const ValueKey('feed_post_media')));
      await tester.pump(const Duration(milliseconds: 100));
      expect(likes, 1);
      expect(taps, 0);
      expect(find.byKey(const ValueKey('heart_burst')), findsOneWidget);
      await tester.pump(const Duration(seconds: 2));
      await tester.tap(find.byKey(const ValueKey('feed_post_like')));
      expect(taps, 1);
      expect(likes, 1);
    });

    _tw('draws counts, time, views, the first comment on one line and "view all comments"', (tester) async {
      await tester.pumpWidget(kitHost(SingleChildScrollView(child: _post())));
      for (final t in ['Ahmed Samir', '5 min ago', '129', '14', '2.4K', 'View all comments (14)']) {
        expect(find.text(t), findsOneWidget, reason: t);
      }
      final first = tester.getSize(find.byKey(const ValueKey('feed_post_first_comment')));
      expect(first.height, lessThan(24));
      expect(tester.takeException(), isNull);
    });

    _tw('the media keeps the shape the caller gives', (tester) async {
      for (final ratio in [1.0, 16 / 9, 3 / 4]) {
        await tester.pumpWidget(kitHost(SingleChildScrollView(
          child: AppFeedPostCard(publisherName: 'x', media: const SizedBox.expand(), mediaAspectRatio: ratio),
        )));
        final s = tester.getSize(find.byKey(const ValueKey('feed_post_media')));
        expect(s.width / s.height, closeTo(ratio, 0.02), reason: '$ratio');
      }
    });

    _tw('the search words are marked in the body and in the first comment, and only there', (tester) async {
      await tester.pumpWidget(kitHost(SingleChildScrollView(child: _post(highlight: 'good morning'))));
      final marked = tester
          .widgetList<RichText>(find.byType(RichText))
          .expand((r) => _spans(r.text))
          .where((s) => s.style?.backgroundColor != null)
          .map((s) => s.text)
          .toList();
      expect(marked, ['Good morning', 'Good morning']);
    });

    _tw('a post with nothing but a name draws no empty rows and no overflow', (tester) async {
      await tester.pumpWidget(kitHost(const SingleChildScrollView(child: AppFeedPostCard(publisherName: 'x'))));
      expect(tester.takeException(), isNull);
      expect(find.byKey(const ValueKey('feed_post_media')), findsNothing);
      expect(find.byKey(const ValueKey('feed_post_like')), findsNothing);
      expect(find.byKey(const ValueKey('feed_post_first_comment')), findsNothing);
    });

    _tw('Arabic, a follow chip and a long name fit with no overflow; the follow chip sits before the menu', (tester) async {
      await tester.pumpWidget(kitHost(
        SingleChildScrollView(
          child: AppFeedPostCard(
            publisherName: 'نور الهدى عبد الرحمن محمد السيد الشريف ' * 3,
            publisherAvatar: _avatar(),
            time: 'من ساعتين',
            headerAction: const AppPillAction(label: 'متابعة'),
            trailing: const Icon(Icons.more_horiz, key: ValueKey('menu')),
            body: 'من أجمل الأماكن اللي زرتها السنة دي، أنصحكم تروحوها',
            media: const SizedBox.expand(),
            likeLabel: '48',
            commentLabel: '6',
            viewsLabel: '860',
            firstCommentName: 'كريم عادل',
            firstCommentText: 'حلو أوي، تسلم إيدك',
            allCommentsLabel: 'عرض كل التعليقات (6)',
          ),
        ),
        dir: TextDirection.rtl,
      ));
      expect(tester.takeException(), isNull);
      expect(tester.getCenter(find.byKey(const ValueKey('pill_action'))).dx, greaterThan(tester.getCenter(find.byKey(const ValueKey('menu'))).dx));
    });

    forEveryIdentity('the liked heart reads on the card and differs from the unliked one', (tester, identity, look) async {
      await tester.pumpWidget(kitHost(SingleChildScrollView(child: Column(children: [_post(liked: true), _post()]))));
      final liked = tester.widget<AppSvgIcon>(_svg('heart_filled'));
      expect(contrast(liked.color!, AppRole.surface), greaterThanOrEqualTo(3), reason: '$identity $look: red heart on the card');
      final plain = tester.widget<AppSvgIcon>(_svg('heart'));
      expect(plain.color, isNot(liked.color));
    });

    forEveryIdentity('the name, the time, the counts and the comment read on the card', (tester, identity, look) async {
      await tester.pumpWidget(kitHost(SingleChildScrollView(child: _post())));
      for (final t in ['Ahmed Samir', '5 min ago', '2.4K', 'View all comments (14)', '129']) {
        final style = tester.widget<Text>(find.text(t)).style!;
        expect(contrast(style.color!, AppRole.surface), greaterThanOrEqualTo(4.5), reason: '$identity $look: $t');
      }
    });
  });

  group('AppSvgIcon', () {
    test('every icon of the kit has its file, and the folder is in the pubspec', () {
      for (final i in AppSvg.values) {
        expect(File(i.asset).existsSync(), isTrue, reason: i.asset);
        expect(File(i.asset).readAsStringSync(), contains('currentColor'), reason: '${i.asset} is one colour');
      }
      expect(File('pubspec.yaml').readAsStringSync(), contains('- assets/icons/kit/'));
    });

    _tw('draws the file in the colour it is given, at the size it is given', (tester) async {
      await tester.pumpWidget(kitHost(const Center(child: AppSvgIcon(AppSvg.heart, size: 30, color: Color(0xFFAA0000)))));
      final svg = tester.widget<SvgPicture>(find.byType(SvgPicture));
      expect(svg.colorFilter!, const ColorFilter.mode(Color(0xFFAA0000), BlendMode.srcIn));
      expect(tester.getSize(find.byKey(const ValueKey('svg_heart'))).width, closeTo(30, 0.6));
    });

    _tw('a tight parent does not stretch it', (tester) async {
      await tester.pumpWidget(kitHost(const Center(child: SizedBox(width: 44, height: 44, child: AppSvgIcon(AppSvg.image, size: 26)))));
      expect(tester.getSize(find.byKey(const ValueKey('svg_image'))).width, closeTo(26, 0.6));
    });

    _tw('back turns round in a right-to-left screen and nothing else does', (tester) async {
      Widget row() => const Column(children: [AppSvgIcon(AppSvg.back), AppSvgIcon(AppSvg.search)]);
      await tester.pumpWidget(kitHost(row()));
      final ltr = tester.widgetList<Transform>(find.descendant(of: find.byKey(const ValueKey('svg_back')), matching: find.byType(Transform))).length;
      await tester.pumpWidget(kitHost(row(), dir: TextDirection.rtl));
      final rtl = tester.widgetList<Transform>(find.descendant(of: find.byKey(const ValueKey('svg_back')), matching: find.byType(Transform))).length;
      final rtlSearch = tester.widgetList<Transform>(find.descendant(of: find.byKey(const ValueKey('svg_search')), matching: find.byType(Transform))).length;
      expect(rtl, ltr + 1);
      expect(rtlSearch, 0);
    });

    forEveryIdentity('the quiet disc is 96 in the sunken field colour with a thin border and its icon 46 in the secondary ink', (tester, identity, look) async {
      await tester.pumpWidget(kitHost(const Center(child: AppQuietDisc(AppSvg.search))));
      expect(tester.getSize(find.byKey(const ValueKey('quiet_disc'))).width, closeTo(96 * 375 / 375, 0.6));
      final disc = tester.widget<Container>(find.byKey(const ValueKey('quiet_disc'))).decoration! as BoxDecoration;
      expect(disc.color, AppRole.surfaceSunken);
      expect(contrast(disc.color!, ColorManager.scaffoldBg), greaterThan(1.03), reason: '$identity ${look.name}: the disc shows on the page');
      final icon = tester.widget<AppSvgIcon>(find.byType(AppSvgIcon));
      expect(icon.size, 46);
      expect(disc.border, isNotNull, reason: 'the border keeps the disc visible on a dark page');
      expect(icon.color, AppRole.textSecondary);
    });

    forEveryIdentity('the quiet disc takes a diameter (the icon follows) or your own child, and 96 stays the default', (tester, identity, look) async {
      await tester.pumpWidget(kitHost(const Center(child: AppQuietDisc(AppSvg.search, diameter: 108))));
      expect(tester.getSize(find.byKey(const ValueKey('quiet_disc'))).width, closeTo(108, 0.6));
      expect(tester.widget<AppSvgIcon>(find.byType(AppSvgIcon)).size, closeTo(108 * 46 / 96, 0.01));
      await tester.pumpWidget(kitHost(const Center(child: AppQuietDisc.child(SizedBox(key: ValueKey('mine'), width: 10, height: 10), diameter: 108))));
      expect(tester.getSize(find.byKey(const ValueKey('quiet_disc'))).width, closeTo(108, 0.6));
      expect(find.byKey(const ValueKey('mine')), findsOneWidget);
      expect(find.byType(AppSvgIcon), findsNothing);
      final disc = tester.widget<Container>(find.byKey(const ValueKey('quiet_disc'))).decoration! as BoxDecoration;
      expect(disc.color, AppRole.surfaceSunken);
      expect(disc.border, isNotNull);
    });
  });

  group('AppSearchField clear button', () {
    _tw('is a close icon of 16 inside a 28 disc in the border colour, and clears then closes', (tester) async {
      int closed = 0;
      final c = TextEditingController(text: 'abc');
      await tester.pumpWidget(kitHost(AppSearchField(controller: c, hint: 'h', onClose: () => closed++)));
      final disc = tester.widgetList<Container>(find.byType(Container)).firstWhere((x) => x.decoration is BoxDecoration && (x.decoration! as BoxDecoration).shape == BoxShape.circle);
      expect((disc.decoration! as BoxDecoration).color, AppRole.border);
      expect(tester.widget<AppSvgIcon>(_svg('close')).size, 16);
      expect(tester.getSize(find.byWidget(disc)).width, closeTo(28, 0.6));
      expect(find.byKey(const ValueKey('svg_search')), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey('svg_close')));
      expect(c.text, '');
      expect(closed, 1);
    });
  });

  group('AppEmptyState art and primary action', () {
    _tw('the art replaces the icon, and the action is the filled primary button only when asked', (tester) async {
      await tester.pumpWidget(kitHost(AppEmptyState(art: const SizedBox(key: ValueKey('art'), width: 112, height: 112), title: 't', actionLabel: 'Go', onAction: () {}, primaryAction: true)));
      expect(find.byKey(const ValueKey('art')), findsOneWidget);
      expect(find.byIcon(Icons.inbox_outlined), findsNothing);
      expect(tester.widget<AppButton>(find.byType(AppButton)).variant, AppButtonVariant.primary);
      await tester.pumpWidget(kitHost(AppEmptyState(title: 't', actionLabel: 'Go', onAction: () {})));
      expect(find.byKey(const ValueKey('svg_empty')), findsOneWidget, reason: 'no icon and no art: the quiet disc with the kit empty icon');
      expect(tester.widget<AppButton>(find.byType(AppButton)).variant, AppButtonVariant.secondary);
    });
  });

  group('AppSkeleton shapes', () {
    _tw('post, trend strip and status strip render under shimmer without overflow, in Arabic too', (tester) async {
      for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
        await tester.pumpWidget(kitHost(
          SingleChildScrollView(child: Column(children: [AppSkeleton.statusStrip(), AppSkeleton.trendStrip(), AppSkeleton.post(), AppSkeleton.post()])),
          dir: dir,
        ));
        await tester.pump(const Duration(milliseconds: 200));
        expect(tester.takeException(), isNull);
        expect(find.byType(Shimmer), findsWidgets);
      }
    });

    _tw('the post shape has the card of AppFeedPostCard and the trend blocks the size of AppTrendCard', (tester) async {
      await tester.pumpWidget(kitHost(SingleChildScrollView(child: Column(children: [AppSkeleton.trendStrip(count: 2), AppSkeleton.post()]))));
      final trend = tester.getSize(find.descendant(of: find.byKey(const ValueKey('skeleton_trend')), matching: find.byType(AppSkeleton)).at(1));
      expect(trend.width, closeTo(112, 0.6));
      expect(trend.height, closeTo(150, 0.6));
      final card = (tester.widget<Container>(find.byKey(const ValueKey('skeleton_post'))).decoration! as BoxDecoration);
      expect(card.color, AppRole.surface);
      expect(card.border, isNotNull);
      await tester.pump(const Duration(milliseconds: 100));
    });

    _tw('the strip counts follow the argument', (tester) async {
      await tester.pumpWidget(kitHost(Column(children: [AppSkeleton.statusStrip(count: 3)])));
      expect(find.byType(AppSkeleton), findsNWidgets(3));
      expect(tester.getSize(find.byType(AppSkeleton).first).width, closeTo(AppStatusCard.width.w, 0.6));
      await tester.pump(const Duration(milliseconds: 100));
    });

    _tw('the status page skeleton is the size and corner of its card (80x140, 12) and the moments one stays as it was', (tester) async {
      await tester.pumpWidget(kitHost(Column(children: [AppSkeleton.statusStrip(count: 2, ownerRing: true)])));
      final size = tester.getSize(find.byType(AppSkeleton).first);
      expect(size.width, closeTo(AppStatusCard.ringWidth.w, 0.6));
      expect(size.height, closeTo(AppStatusCard.ringHeight.w, 0.6));
      expect(tester.getSize(find.byKey(const ValueKey('skeleton_status'))).height, closeTo(AppStatusCard.ringHeight.w, 0.6));
      final box = tester.widget<Container>(find.descendant(of: find.byType(AppSkeleton).first, matching: find.byType(Container)).first).decoration! as BoxDecoration;
      expect(box.borderRadius, BorderRadius.circular(AppSpace.md.r));
      await tester.pump(const Duration(milliseconds: 100));
      await tester.pumpWidget(kitHost(Column(children: [AppSkeleton.statusStrip(count: 2)])));
      expect(tester.getSize(find.byType(AppSkeleton).first).height, closeTo(AppStatusCard.height.h, 0.6));
      await tester.pump(const Duration(milliseconds: 100));
    });
  });
}

Iterable<TextSpan> _spans(InlineSpan s) sync* {
  if (s is TextSpan) {
    yield s;
    for (final c in s.children ?? const <InlineSpan>[]) {
      yield* _spans(c);
    }
  }
}

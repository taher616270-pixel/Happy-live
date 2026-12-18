import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// AppFeatureIcon and RemoteIcons: the panel's upload over the bundled icon, no blink, and the one-colour / full-colour rule.
const _under = ValueKey('bundled_under');
const _link = 'https://cdn.example.test/app-icons/vip-menu-icon-ab12.webp?v=17';

Widget _icon({bool tint = false, Color? color, String key = 'vip.menu.icon'}) => AppFeatureIcon(
      iconKey: key,
      fallback: (_) => const SizedBox(key: _under, width: 10, height: 10),
      tint: tint,
      color: color,
      size: 32,
    );

VoidCallback? _onLoaded;

Finder get _upload => find.byKey(const ValueKey('app_feature_icon_upload'));

void main() {
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('app_feature_icon').path));

  setUp(() {
    RemoteIcons.reset();
    RemoteIcons.keepOnDevice = false;
    AppFeatureIcon.uploadBuilder = (url, size, fit, onLoaded) {
      _onLoaded = onLoaded;
      return SizedBox(key: ValueKey('up:$url'), width: size, height: size);
    };
  });
  tearDown(() {
    RemoteIcons.reset();
    AppFeatureIcon.uploadBuilder = null;
  });

  group('RemoteIcons', () {
    test('a settings answer without app_icons (an older server) leaves the held links; {} clears them', () {
      RemoteIcons.apply({'app_icons': {'a.b.c': _link}, 'icons_version': 3});
      expect(RemoteIcons.urlFor('a.b.c'), _link);
      expect(RemoteIcons.version, 3);
      RemoteIcons.apply({'title': 'x'});
      expect(RemoteIcons.urlFor('a.b.c'), _link, reason: 'no key = unknown to the server, not "none uploaded"');
      RemoteIcons.apply({'app_icons': <String, dynamic>{}, 'icons_version': 4});
      expect(RemoteIcons.urlFor('a.b.c'), '');
      expect(RemoteIcons.version, 4);
    });

    test('blank links and non-string values are dropped, a non-map value is ignored', () {
      RemoteIcons.apply({'app_icons': {'ok.k': _link, 'blank.k': '  ', 'num.k': 5}});
      expect(RemoteIcons.links.value.keys, ['ok.k']);
      RemoteIcons.apply({'app_icons': 'oops'});
      expect(RemoteIcons.urlFor('ok.k'), _link);
    });

    test('the same answer twice does not notify; a changed link does', () {
      var calls = 0;
      void count() => calls++;
      RemoteIcons.links.addListener(count);
      addTearDown(() => RemoteIcons.links.removeListener(count));
      RemoteIcons.apply({'app_icons': {'a.b.c': _link}});
      RemoteIcons.apply({'app_icons': {'a.b.c': _link}});
      expect(calls, 1);
      RemoteIcons.apply({'app_icons': {'a.b.c': '${_link}9'}});
      expect(calls, 2);
    });

    test('the app-check cache_update name is icons', () {
      expect(RemoteIcons.isStale({'colors', 'icons'}), isTrue);
      expect(RemoteIcons.isStale({'colors'}), isFalse);
    });

    test('a link is an svg by its path, not by its query', () {
      expect(AppFeatureIcon.isSvgLink('https://x.test/a/b.svg?v=1'), isTrue);
      expect(AppFeatureIcon.isSvgLink('https://x.test/a/b.SVG'), isTrue);
      expect(AppFeatureIcon.isSvgLink('https://x.test/a/b.webp?name=c.svg'), isFalse);
    });
  });

  group('AppFeatureIcon', () {
    testWidgets('no upload: the bundled icon, nothing over it', (tester) async {
      await tester.pumpWidget(kitHost(_icon()));
      expect(find.byKey(_under), findsOneWidget);
      expect(_upload, findsNothing);
    });

    testWidgets('an unknown key is just the bundled icon', (tester) async {
      RemoteIcons.apply({'app_icons': {'other.menu.icon': _link}});
      await tester.pumpWidget(kitHost(_icon()));
      expect(find.byKey(_under), findsOneWidget);
      expect(_upload, findsNothing);
    });

    testWidgets('an upload is drawn over the bundled icon, which stays under it (no blink, no empty box)', (tester) async {
      RemoteIcons.apply({'app_icons': {'vip.menu.icon': _link}});
      await tester.pumpWidget(kitHost(_icon()));
      expect(find.byKey(_under), findsOneWidget);
      expect(find.byKey(const ValueKey('up:$_link')), findsOneWidget);
      expect(tester.getSize(find.byType(AppFeatureIcon)), const Size(32, 32));
    });

    testWidgets('a settings answer that lands later repaints the icon, and a reset takes the upload away', (tester) async {
      await tester.pumpWidget(kitHost(_icon()));
      expect(_upload, findsNothing);
      RemoteIcons.apply({'app_icons': {'vip.menu.icon': _link}});
      await tester.pump();
      expect(_upload, findsOneWidget);
      RemoteIcons.apply({'app_icons': <String, dynamic>{}});
      await tester.pump();
      expect(_upload, findsNothing);
    });

    testWidgets('transparency: while the upload loads the bundled icon is painted under it, and once the upload is on screen the bundled one is not painted (it holds the room)', (tester) async {
      RemoteIcons.apply({'app_icons': {'vip.menu.icon': _link}});
      await tester.pumpWidget(kitHost(_icon()));
      Finder hidden() => find.ancestor(of: find.byKey(_under), matching: find.byWidgetPredicate((w) => w is Visibility && !w.visible));
      expect(hidden(), findsNothing, reason: 'before the upload is there the bundled icon is what is seen');
      final stack = tester.widget<Stack>(find.descendant(of: find.byType(AppFeatureIcon), matching: find.byType(Stack)).first);
      expect(stack.children.first, isA<Visibility>(), reason: 'the bundled icon is the lower layer');
      expect(stack.children.last, isA<Positioned>(), reason: 'the upload is the upper layer');
      final before = tester.getSize(find.byType(AppFeatureIcon));
      _onLoaded!();
      await tester.pump();
      expect(hidden(), findsOneWidget, reason: 'a transparent upload must not show the old icon through it');
      expect(find.byKey(const ValueKey('up:$_link')), findsOneWidget);
      expect(tester.getSize(find.byType(AppFeatureIcon)), before, reason: 'the size does not move');
    });

    testWidgets('a new link starts again: the bundled icon is back under it until it is on screen', (tester) async {
      RemoteIcons.apply({'app_icons': {'vip.menu.icon': _link}});
      await tester.pumpWidget(kitHost(_icon()));
      _onLoaded!();
      await tester.pump();
      RemoteIcons.apply({'app_icons': {'vip.menu.icon': '${_link}9'}});
      await tester.pump();
      expect(find.ancestor(of: find.byKey(_under), matching: find.byWidgetPredicate((w) => w is Visibility && !w.visible)), findsNothing);
    });

    testWidgets('the bundled picture is an asset image when no fallback builder is given', (tester) async {
      await tester.pumpWidget(kitHost(const AppFeatureIcon(iconKey: 'a.b.c', fallbackAsset: 'assets/images/app_icon.png', size: 24)));
      final image = tester.widget<Image>(find.byType(Image));
      expect((image.image as AssetImage).assetName, 'assets/images/app_icon.png');
    });

    forEveryLook('tint: a full-colour icon is never recoloured, whatever colour is handed', (tester, look) async {
      RemoteIcons.apply({'app_icons': {'vip.menu.icon': _link}});
      await tester.pumpWidget(kitHost(_icon(color: const Color(0xFFFF0000))));
      expect(find.descendant(of: find.byType(AppFeatureIcon), matching: find.byType(ColorFiltered)), findsNothing, reason: look.toString());
    });

    forEveryLook('tint: a one-colour icon is drawn in the colour handed, and in the text role when none', (tester, look) async {
      RemoteIcons.apply({'app_icons': {'vip.menu.icon': _link}});
      await tester.pumpWidget(kitHost(_icon(tint: true, color: const Color(0xFF123456))));
      final filters = tester.widgetList<ColorFiltered>(find.descendant(of: find.byType(AppFeatureIcon), matching: find.byType(ColorFiltered))).toList();
      expect(filters, hasLength(1), reason: 'the upload only: a builder fallback is its own colours');
      expect(filters.single.colorFilter, const ColorFilter.mode(Color(0xFF123456), BlendMode.srcIn));

      await tester.pumpWidget(kitHost(_icon(tint: true)));
      final none = tester.widget<ColorFiltered>(find.descendant(of: find.byType(AppFeatureIcon), matching: find.byType(ColorFiltered)));
      expect(none.colorFilter, ColorFilter.mode(AppRole.textPrimary, BlendMode.srcIn), reason: look.toString());
    });
  });

  group('NavBarIcon', () {
    setUp(() => AppFeatureIcon.uploadBuilder = null);
    testWidgets('the key without its state: the upload of <key>.active wins over the bundled icon, <key>.inactive is separate', (tester) async {
      RemoteIcons.apply({'app_icons': {'base.nav.slot_1.active': _link}});
      Widget bar(bool selected) => NavBarIcon(tabIndex: 99, isSelected: selected, size: 24, iconKey: 'base.nav.slot_1', fallbackWidget: const SizedBox(key: _under));
      await tester.pumpWidget(kitHost(bar(true)));
      expect(tester.widget<CacheImageWidget>(find.byType(CacheImageWidget)).url, _link);
      await tester.pumpWidget(kitHost(bar(false)));
      expect(find.byType(CacheImageWidget), findsNothing);
      expect(find.byKey(_under), findsOneWidget);
    });

    testWidgets('order: the panel upload, then the link of an older server (colors.nav_icons by position), then the bundled icon', (tester) async {
      final saved = ColorManager.navIcons;
      addTearDown(() => ColorManager.navIcons = saved);
      ColorManager.navIcons = [const NavIconUrls(active: 'https://old.example.test/a.webp', inactive: 'https://old.example.test/i.webp')];
      Widget bar(bool selected) => NavBarIcon(tabIndex: 0, isSelected: selected, size: 24, iconKey: 'base.nav.slot_1', fallbackWidget: const SizedBox(key: _under));
      String? seen(WidgetTester t) => t.widgetList<CacheImageWidget>(find.byType(CacheImageWidget)).map((w) => w.url).singleOrNull;

      await tester.pumpWidget(kitHost(bar(true)));
      expect(seen(tester), 'https://old.example.test/a.webp', reason: 'no upload: the older server link');
      expect(find.byKey(_under), findsOneWidget, reason: 'the bundled icon is under it while it loads');

      RemoteIcons.apply({'app_icons': {'base.nav.slot_1.active': _link}});
      await tester.pump();
      expect(seen(tester), _link, reason: 'the upload wins over the older server link');

      await tester.pumpWidget(kitHost(bar(false)));
      expect(seen(tester), 'https://old.example.test/i.webp', reason: 'the other state has no upload');

      ColorManager.navIcons = const [];
      await tester.pumpWidget(kitHost(bar(false)));
      await tester.pump();
      expect(find.byType(CacheImageWidget), findsNothing);
      expect(find.byKey(_under), findsOneWidget, reason: 'nothing from the server: the bundled icon');
    });

    testWidgets('the picture of a tab draws no loading shimmer or placeholder (hideStates)', (tester) async {
      RemoteIcons.apply({'app_icons': {'base.nav.slot_1.active': _link}});
      await tester.pumpWidget(kitHost(const NavBarIcon(tabIndex: 99, isSelected: true, size: 24, iconKey: 'base.nav.slot_1', fallbackWidget: SizedBox(key: _under))));
      final picture = tester.widget<CacheImageWidget>(find.byType(CacheImageWidget));
      expect(picture.hideStates, isTrue);
      expect(picture.skipLoadingPlaceholder, isTrue);
    });

    testWidgets('with no key it is as it was: the bundled fallback', (tester) async {
      RemoteIcons.apply({'app_icons': {'base.nav.slot_1.active': _link}});
      await tester.pumpWidget(kitHost(const NavBarIcon(tabIndex: 99, isSelected: true, size: 24, fallbackWidget: SizedBox(key: _under))));
      expect(find.byType(CacheImageWidget), findsNothing);
      expect(find.byKey(_under), findsOneWidget);
    });
  });
}

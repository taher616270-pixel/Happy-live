import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The kit pieces a tier page (centre, settings, bag, store) is built from. They draw what they are given: the tier colours come in as [AppLevelColors],
/// every other colour is a role, and none of them knows what a "VIP" is.
const _cream = Color(0xFFE8DCC0);
const _gold = Color(0xFFC9A227);
const _tier = AppLevelColors(color: _gold, light: _cream);
const _other = AppLevelColors(color: Color(0xFF2266CC), light: Color(0xFFAACCFF));

void phone(WidgetTester tester) {
  tester.view.physicalSize = const Size(375, 812);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
}

Widget _badge() => const SizedBox.expand(child: ColoredBox(color: Color(0xFF8899AA)));

Widget _host(Widget child, {TextDirection dir = TextDirection.ltr}) => kitHost(SingleChildScrollView(child: child), dir: dir);

Color _textColor(WidgetTester t, String text) => t.widget<Text>(find.text(text)).style!.color!;

void main() {
  group('AppLevelHero', () {
    testWidgets('title and bar take the tier colours it is given, and follow a change of them', (tester) async {
      phone(tester);
      Widget hero(AppLevelColors c) => _host(AppLevelHero(emblem: _badge(), title: 'VIP 1', caption: '36 of 60 days left', progress: 0.6, colors: c));
      await tester.pumpWidget(hero(_tier));
      expect(_textColor(tester, 'VIP 1'), _cream);
      final bar = find.descendant(of: find.byType(AppLevelHero), matching: find.byWidgetPredicate((w) => w is ColoredBox && w.color == _cream));
      expect(bar, findsOneWidget);
      await tester.pumpWidget(hero(_other));
      expect(_textColor(tester, 'VIP 1'), _other.light);
    });

    testWidgets('the bar is filled to the progress, from the start edge in both reading directions', (tester) async {
      phone(tester);
      for (final dir in TextDirection.values) {
        await tester.pumpWidget(_host(AppLevelHero(emblem: _badge(), title: 't', progress: 0.5, colors: _tier), dir: dir));
        final fill = find.byWidgetPredicate((w) => w is ColoredBox && w.color == _cream);
        final track = tester.getRect(find.ancestor(of: fill, matching: find.byType(ClipRRect)));
        final part = tester.getRect(fill);
        expect(part.width, closeTo(track.width / 2, 0.5));
        expect(dir == TextDirection.ltr ? part.left : part.right, closeTo(dir == TextDirection.ltr ? track.left : track.right, 0.5), reason: '$dir');
      }
    });

    testWidgets('the action button shows and answers; with no handler or no label there is none', (tester) async {
      phone(tester);
      var taps = 0;
      await tester.pumpWidget(_host(AppLevelHero(emblem: _badge(), title: 't', actionLabel: 'Renew', actionIcon: Icons.refresh, onAction: () => taps++, colors: _tier)));
      await tester.tap(find.text('Renew'));
      expect(taps, 1);
      await tester.pumpWidget(_host(AppLevelHero(emblem: _badge(), title: 't', actionLabel: 'Renew', colors: _tier)));
      expect(find.text('Renew'), findsNothing);
    });

    testWidgets('locked: the badge is behind a lock; unlocked has none', (tester) async {
      phone(tester);
      await tester.pumpWidget(_host(AppLevelHero(emblem: _badge(), title: 'Join', locked: true)));
      expect(find.byIcon(Icons.lock_outline_rounded), findsOneWidget);
      await tester.pumpWidget(_host(AppLevelHero(emblem: _badge(), title: 'Join')));
      expect(find.byIcon(Icons.lock_outline_rounded), findsNothing);
    });

    testWidgets('a pill, a status and a caption are drawn when given', (tester) async {
      phone(tester);
      await tester.pumpWidget(_host(AppLevelHero(emblem: _badge(), title: 'VIP 2', pill: '30 days', status: 'Your level', caption: 'Includes 7')));
      for (final t in ['30 days', 'Your level', 'Includes 7']) {
        expect(find.text(t), findsOneWidget);
      }
    });
  });

  group('AppEntryTile', () {
    testWidgets('is 78 tall, and a tap reaches the screen', (tester) async {
      phone(tester);
      var taps = 0;
      await tester.pumpWidget(_host(Row(children: [Expanded(child: AppEntryTile(icon: Icons.settings, title: 'Settings', subtitle: 'Set yours', onTap: () => taps++))])));
      expect(tester.getSize(find.byType(AppEntryTile)).height, 78.h);
      await tester.tap(find.text('Settings'));
      expect(taps, 1);
    });

    testWidgets('three looks: framed takes the tier colour, plain the quiet border, filled the accent', (tester) async {
      phone(tester);
      Color edge(WidgetTester t) => ((t.widget<Material>(find.descendant(of: find.byType(AppEntryTile), matching: find.byType(Material)).first)).shape! as RoundedRectangleBorder).side.color;
      Future<Color> of(AppEntryStyle s) async {
        await tester.pumpWidget(_host(AppEntryTile(icon: Icons.lock, title: 'T', onTap: () {}, style: s, colors: _tier)));
        return edge(tester);
      }

      expect(await of(AppEntryStyle.framed), _gold);
      expect(await of(AppEntryStyle.plain), AppRole.fixedDarkBorder);
      expect(await of(AppEntryStyle.filled), AppRole.accent);
    });

    testWidgets('a count draws a dot, zero draws none', (tester) async {
      phone(tester);
      await tester.pumpWidget(_host(AppEntryTile(icon: Icons.lock, title: 'T', onTap: () {}, count: 3)));
      expect(find.text('3'), findsOneWidget);
      await tester.pumpWidget(_host(AppEntryTile(icon: Icons.lock, title: 'T', onTap: () {})));
      expect(find.byType(AppCountDot), findsNothing);
      expect(find.text('0'), findsNothing);
    });
  });

  group('AppSettingRow', () {
    testWidgets('a switch row flips and reports the new value', (tester) async {
      phone(tester);
      bool? got;
      await tester.pumpWidget(_host(AppSettingRow(icon: Icons.chat, title: 'Bubble', subtitle: 'The look', value: false, onChanged: (v) => got = v, colors: _tier)));
      await tester.tap(find.byType(AppSwitch));
      expect(got, isTrue);
    });

    testWidgets('locked: the lock and where it opens up show, the switch answers nothing, and the row is dimmed', (tester) async {
      phone(tester);
      var changed = 0;
      await tester.pumpWidget(_host(AppSettingRow(icon: Icons.chat, title: 'Read', value: false, onChanged: (_) => changed++, lockedLabel: 'Available in VIP 2')));
      expect(find.text('Available in VIP 2'), findsOneWidget);
      expect(find.byIcon(Icons.lock_outline_rounded), findsOneWidget);
      expect(find.byType(AppSwitch), findsNothing, reason: 'a locked row shows the lock instead of the switch');
      expect(tester.widget<Opacity>(find.byType(Opacity).first).opacity, lessThan(1));
      expect(changed, 0);
    });

    testWidgets('read-only: a check and the label; off draws no check', (tester) async {
      phone(tester);
      await tester.pumpWidget(_host(const AppSettingRow(icon: Icons.chat, title: 'T', statusLabel: 'On')));
      expect(find.byIcon(Icons.check_rounded), findsOneWidget);
      await tester.pumpWidget(_host(const AppSettingRow(icon: Icons.chat, title: 'T', statusLabel: 'Off', statusOn: false)));
      expect(find.byIcon(Icons.check_rounded), findsNothing);
    });

    testWidgets('the icon frame is the tier colour when open and the quiet border when locked', (tester) async {
      phone(tester);
      Color frame(WidgetTester t) => (t.widgetList<Container>(find.byType(Container)).map((c) => c.decoration).whereType<BoxDecoration>().firstWhere((d) => d.shape == BoxShape.circle).border! as Border).top.color;
      await tester.pumpWidget(_host(const AppSettingRow(icon: Icons.chat, title: 'T', statusLabel: 'On', colors: _tier)));
      expect(frame(tester), _gold);
      await tester.pumpWidget(_host(const AppSettingRow(icon: Icons.chat, title: 'T', lockedLabel: 'x', colors: _tier)));
      expect(frame(tester), AppRole.fixedDarkBorder);
    });
    testWidgets('leading: the given picture is drawn in the icon frame, clipped round, and no icon shows', (tester) async {
      phone(tester);
      await tester.pumpWidget(_host(const AppSettingRow(leading: SizedBox.expand(key: Key('pic')), title: 'T', statusLabel: 'On', colors: _tier)));
      final frame = tester.getSize(find.ancestor(of: find.byKey(const Key('pic')), matching: find.byType(ClipOval)).first);
      expect(frame, Size(36.r - 3, 36.r - 3), reason: "the icon frame (36 round) less its 1.5 border");
      expect(find.byType(Icon).evaluate().where((e) => (e.widget as Icon).icon == Icons.chat), isEmpty);
    });

    testWidgets('leadingImage: a picture that fails to load falls back to the icon', (tester) async {
      phone(tester);
      await tester.pumpWidget(_host(AppSettingRow(
        icon: Icons.chat,
        leading: AppSettingRow.leadingImage(const Image(image: _BrokenImage()), Icons.chat, _gold),
        title: 'T',
        statusLabel: 'On',
      )));
      await tester.pump();
      expect(find.byIcon(Icons.chat), findsOneWidget);
    });
  });

  group('AppNextLevelCard', () {
    testWidgets('title and tag follow the tier colours; the unlock icons and the line are drawn', (tester) async {
      phone(tester);
      await tester.pumpWidget(_host(AppNextLevelCard(
        emblem: _badge(),
        caption: 'Next level',
        title: 'VIP 2',
        tag: 'In the store',
        unlocks: const [Icons.visibility_off, Icons.person_off],
        unlocksLead: 'Unlocks 2 privileges:',
        unlocksItems: 'Hide Read, Hide Visits',
        colors: _tier,
      )));
      expect(_textColor(tester, 'VIP 2'), _cream);
      expect(find.byIcon(Icons.visibility_off), findsOneWidget);
      expect(find.byIcon(Icons.person_off), findsOneWidget);
      expect(find.textContaining('Unlocks 2 privileges:', findRichText: true), findsOneWidget);
      final tag = find.ancestor(of: find.text('In the store'), matching: find.byType(DecoratedBox)).first;
      expect((tester.widget<DecoratedBox>(tag).decoration as BoxDecoration).color, _cream);
    });
  });

  group('AppStoreBottomBar', () {
    testWidgets('the shortfall replaces the note and is not the note colour; the button answers', (tester) async {
      phone(tester);
      var taps = 0;
      await tester.pumpWidget(_host(AppStoreBottomBar(price: '2,500,000', unit: 'coins', note: 'for 30 days', shortfall: 'You need 1,300,000 more', actionLabel: 'Recharge', onAction: () => taps++, action: AppStoreAction.outlined)));
      expect(find.text('for 30 days'), findsNothing);
      expect(find.text('You need 1,300,000 more'), findsOneWidget);
      expect(_textColor(tester, 'You need 1,300,000 more'), isNot(AppRole.fixedDarkTextSecondary));
      await tester.tap(find.text('Recharge'));
      expect(taps, 1);
    });

    testWidgets('light takes the tier pale colour; primary the accent; the price and the duration are there', (tester) async {
      phone(tester);
      Color fill(WidgetTester t) => t.widget<Material>(find.ancestor(of: find.text('Go'), matching: find.byType(Material)).first).color!;
      await tester.pumpWidget(_host(AppStoreBottomBar(price: '1,000', note: 'for 30 days', actionLabel: 'Go', onAction: () {}, action: AppStoreAction.light, colors: _tier)));
      expect(fill(tester), _cream);
      expect(find.text('for 30 days'), findsOneWidget);
      await tester.pumpWidget(_host(AppStoreBottomBar(price: '1,000', actionLabel: 'Go', onAction: () {})));
      expect(fill(tester), AppRole.accent);
    });

    testWidgets('loading does not answer a tap', (tester) async {
      phone(tester);
      var taps = 0;
      await tester.pumpWidget(_host(AppStoreBottomBar(price: '1', actionLabel: 'Go', onAction: () => taps++, loading: true)));
      await tester.tap(find.byType(InkWell));
      expect(taps, 0);
    });
  });

  group('AppItemTile', () {
    testWidgets('imageBackdrop: a sunken field sits behind the picture so a pale one reads on the card; off by default', (tester) async {
      phone(tester);
      Finder field() => find.descendant(of: find.byType(AppItemTile), matching: find.byWidgetPredicate((w) => w is ColoredBox && w.color == AppRole.surfaceSunken));
      await tester.pumpWidget(_host(SizedBox(width: 170, height: 230, child: AppItemTile(image: _badge(), title: 'a', onTap: () {}))));
      expect(field(), findsNothing);
      await tester.pumpWidget(_host(SizedBox(width: 170, height: 230, child: AppItemTile(image: _badge(), title: 'a', onTap: () {}, imageBackdrop: true))));
      expect(field(), findsOneWidget);
    });

    /// The card of the store's bag as it was drawn before it moved into the kit (BagProductItem.build, with its bloc and its picture swapped for the
    /// same stand-ins), so the two can be compared pixel for pixel.
    Widget original(BuildContext context, {required bool selected, required String name, required String duration, double? progress}) {
      return InkWell(
        onTap: () {},
        child: Container(
          margin: context.paddingAll(5),
          decoration: BoxDecoration(
            borderRadius: 15.radius,
            border: selected ? Border.all(color: AppRole.focusRing, width: 2) : null,
            color: ColorManager.surfaceCardColor,
          ),
          child: Stack(
            children: [
              Column(
                mainAxisAlignment: MainAxisAlignment.start,
                children: [
                  Align(
                    alignment: AlignmentDirectional.topEnd,
                    child: IconButton(onPressed: () {}, icon: const Icon(Icons.play_circle_outline, size: 20)),
                  ),
                  SizedBox(width: 100.w, height: 110.h, child: _badge()),
                  Padding(
                    padding: context.paddingSymmetric(horizontal: 6),
                    child: Text(name, maxLines: 1, overflow: TextOverflow.ellipsis, textAlign: TextAlign.center, style: context.bodyMedium.size(14).w600.colorExt(ColorManager.textPrimary)),
                  ),
                  Flexible(
                    child: Padding(
                      padding: context.paddingAll(3),
                      child: TextWidget(duration, isTranslate: false, maxLines: 2, textAlign: TextAlign.center, style: context.bodyMedium.size(12).w600.colorExt(ColorManager.secondaryText), overflow: TextOverflow.ellipsis),
                    ),
                  ),
                  20.wBox,
                ],
              ),
              if (progress != null)
                Stack(
                  children: [
                    Container(decoration: BoxDecoration(color: AppRole.shadow(0.45), borderRadius: 15.radius)),
                    Positioned.fill(
                      child: Center(
                        child: Padding(padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w), child: AppProgress.linear(value: progress, color: AppRole.onDark)),
                      ),
                    ),
                  ],
                ),
            ],
          ),
        ),
      );
    }

    Widget kitTile({required bool selected, required String name, required String duration, double? progress, String? badge}) => AppItemTile(
          image: _badge(),
          title: name,
          subtitle: duration,
          selected: selected,
          mark: badge,
          preview: const Icon(Icons.play_circle_outline, size: 20),
          onPreview: () {},
          onTap: () {},
          loadingProgress: progress,
        );

    Future<List<int>> paint(WidgetTester tester, Widget Function(BuildContext) tile) async {
      final key = GlobalKey();
      await tester.pumpWidget(kitHost(Align(alignment: Alignment.topLeft, child: RepaintBoundary(key: key, child: SizedBox(width: 170.w, height: 230.h, child: Builder(builder: tile))))));
      late List<int> bytes;
      await tester.runAsync(() async {
        final image = await (key.currentContext!.findRenderObject()! as RenderRepaintBoundary).toImage();
        bytes = (await image.toByteData(format: ui.ImageByteFormat.rawRgba))!.buffer.asUint8List();
      });
      return bytes;
    }

    for (final (label, selected, progress) in [('plain', false, null), ('selected', true, null), ('fetching', false, 0.4)]) {
      forEveryIdentity('the same pixels as the store card it replaces: $label', (tester, identity, look) async {
        final a = await paint(tester, (c) => original(c, selected: selected, name: 'VIP 1', duration: '3 days left - 5 days', progress: progress));
        final b = await paint(tester, (c) => kitTile(selected: selected, name: 'VIP 1', duration: '3 days left - 5 days', progress: progress));
        expect(b.length, a.length);
        expect(b, orderedEquals(a));
      });
    }

    testWidgets('a tap, the preview tap and the badge', (tester) async {
      phone(tester);
      var tap = 0, preview = 0;
      await tester.pumpWidget(kitHost(SizedBox(width: 170.w, height: 230.h, child: AppItemTile(image: _badge(), title: 'VIP 1', mark: 'In use', preview: const Icon(Icons.visibility), onPreview: () => preview++, onTap: () => tap++))));
      expect(find.text('In use'), findsOneWidget);
      await tester.tap(find.byIcon(Icons.visibility));
      expect(preview, 1);
      expect(tap, 0, reason: 'the preview button does not select the tile');
      await tester.tap(find.text('VIP 1'));
      expect(tap, 1);
    });

    testWidgets('with no preview the room stays, so the tiles of a row line up', (tester) async {
      phone(tester);
      Future<double> top(Widget preview) async {
        await tester.pumpWidget(kitHost(SizedBox(width: 170.w, height: 230.h, child: AppItemTile(image: _badge(), title: 'VIP 1', preview: preview == const SizedBox() ? null : preview, onTap: () {}))));
        return tester.getTopLeft(find.text('VIP 1')).dy;
      }

      expect(await top(const SizedBox()), await top(const Icon(Icons.visibility)));
    });
  });

  group('AppRecipientSheet', () {
    Widget sheet(AppRecipientLookup l, {VoidCallback? onSend, TextEditingController? c}) => kitHost(
          SingleChildScrollView(
            child: AppRecipientSheet(
              thumb: _badge(),
              title: 'VIP 1',
              chip: '7 days',
              primaryLabel: 'Use now',
              primaryHint: 'Its 7 days start now',
              dividerLabel: 'or send it as a gift',
              fieldLabel: "Recipient's ID",
              controller: c ?? TextEditingController(),
              lookup: l,
              recipientName: 'Sara Mahmoud',
              recipientId: const Text('ID 482910'),
              notFoundText: 'No user has this ID',
              sendLabel: 'Send gift',
              onSend: onSend,
              onPrimary: () {},
            ),
          ),
        );

    testWidgets('idle: no error, no person, the send button is off', (tester) async {
      phone(tester);
      var sent = 0;
      await tester.pumpWidget(sheet(AppRecipientLookup.idle, onSend: () => sent++));
      expect(find.text('No user has this ID'), findsNothing);
      expect(find.text('Sara Mahmoud'), findsNothing);
      await tester.tap(find.text('Send gift'));
      expect(sent, 0);
    });

    testWidgets('not found: the error shows on the field and the send button stays off', (tester) async {
      phone(tester);
      var sent = 0;
      await tester.pumpWidget(sheet(AppRecipientLookup.notFound, onSend: () => sent++));
      expect(find.text('No user has this ID'), findsOneWidget);
      await tester.tap(find.text('Send gift'));
      expect(sent, 0);
    });

    testWidgets('found: the person is shown as chosen and the send button answers', (tester) async {
      phone(tester);
      var sent = 0;
      await tester.pumpWidget(sheet(AppRecipientLookup.found, onSend: () => sent++));
      expect(find.text('Sara Mahmoud'), findsOneWidget);
      expect(find.text('ID 482910'), findsOneWidget);
      await tester.ensureVisible(find.text('Send gift'));
      await tester.tap(find.text('Send gift'));
      expect(sent, 1);
    });

    testWidgets('searching: a spinner on the field; typing reaches the screen', (tester) async {
      phone(tester);
      final typed = <String>[];
      final c = TextEditingController();
      await tester.pumpWidget(kitHost(SingleChildScrollView(
        child: AppRecipientSheet(thumb: _badge(), title: 't', controller: c, lookup: AppRecipientLookup.searching, primaryLabel: 'Use', sendLabel: 'Send', fieldLabel: 'ID', onChanged: typed.add),
      )));
      expect(find.byType(CircularProgressIndicator), findsOneWidget);
      await tester.enterText(find.byType(EditableText), '482910');
      expect(typed.last, '482910');
    });
  });

  group('AppTabKind.onMedia scrolls', () {
    testWidgets('many level tabs: the strip scrolls sideways, the bar still has no band and a tap selects', (tester) async {
      phone(tester);
      late TabController controller;
      await tester.pumpWidget(kitHost(DefaultTabController(
        length: 8,
        child: Builder(builder: (context) {
          controller = DefaultTabController.of(context);
          return AppTabBar(kind: AppTabKind.onMedia, isScrollable: true, labels: [for (var i = 1; i <= 8; i++) 'VIP $i']);
        }),
      )));
      expect(find.byKey(appTabScrimKey), findsNothing);
      final lastBefore = tester.getTopLeft(find.text('VIP 8')).dx;
      expect(lastBefore, greaterThan(375), reason: 'the last tab starts off the screen');
      await tester.drag(find.byType(TabBar), const Offset(-600, 0));
      await tester.pumpAndSettle();
      expect(tester.getTopLeft(find.text('VIP 8')).dx, lessThan(lastBefore));
      await tester.tap(find.text('VIP 8'));
      await tester.pumpAndSettle();
      expect(controller.index, 7);
    });
  });
}

class _BrokenImage extends ImageProvider<_BrokenImage> {
  const _BrokenImage();
  @override
  Future<_BrokenImage> obtainKey(ImageConfiguration configuration) => Future.value(this);
  @override
  ImageStreamCompleter loadImage(_BrokenImage key, ImageDecoderCallback decode) => OneFrameImageStreamCompleter(Future<ImageInfo>.error(StateError('broken')));
}

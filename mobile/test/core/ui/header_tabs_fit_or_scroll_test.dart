import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import '../../support/golden_fonts.dart';

/// A page-header tab row (the ranking boards "Wealth, Charm, Games, Lucky Gift, ...", the home header) at 320 and 360, text x1 and x1.3, English and Arabic:
/// when the tabs fit, every one is whole inside the screen; when they do not, the row scrolls, and the tab that becomes active (a tap or a swipe of the pages)
/// is brought to the middle of the row (or as near as the ends allow) and is fully on screen. The words are drawn at 12 or more.
enum _Bar { header, onMedia }

const _en = [
  'Wealth',
  'Charm',
  'Games',
  'Lucky Gift',
  'Family',
  'CP',
  'Agency',
];
const _fewEn = ['Wealth', 'Charm', 'CP'];
const _fewAr = ['الثروة', 'الجاذبية', 'الثنائي'];
const _ar = [
  'الثروة',
  'الجاذبية',
  'الألعاب',
  'الهدايا المحظوظة',
  'العائلة',
  'الثنائي',
  'الوكالة',
];

class _Host extends StatefulWidget {
  const _Host({
    required this.bar,
    required this.labels,
    required this.onController,
    this.initial = 0,
  });
  final int initial;
  final _Bar bar;
  final List<String> labels;
  final void Function(TabController) onController;
  @override
  State<_Host> createState() => _HostState();
}

class _HostState extends State<_Host> with SingleTickerProviderStateMixin {
  late final TabController c = TabController(
    length: widget.labels.length,
    vsync: this,
    initialIndex: widget.initial,
  );
  @override
  void initState() {
    super.initState();
    widget.onController(c);
  }

  @override
  void dispose() {
    c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    body: SafeArea(
      child: Column(
        children: [
          if (widget.bar == _Bar.header)
            AppHeaderTabBar(
              controller: c,
              tabs: [for (final l in widget.labels) AppHeaderTab(label: l)],
            )
          else
            SizedBox(
              height: 32.h,
              child: AppTabBar(
                kind: AppTabKind.onMedia,
                controller: c,
                isScrollable: true,
                tabs: [for (final l in widget.labels) Text(l)],
              ),
            ),
          Expanded(
            child: AppTabPages(
              controller: c,
              children: [
                for (final l in widget.labels) Center(child: Text('page $l')),
              ],
            ),
          ),
        ],
      ),
    ),
  );
}

final GlobalKey _shotKey = GlobalKey();

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUpAll(() async => loadGoldenFonts());

  for (final bar in _Bar.values) {
    for (final lang in ['en', 'ar']) {
      for (final width in [320.0, 360.0]) {
        for (final scale in [1.0, 1.3]) {
          final at = '${bar.name} ${width.toInt()} $lang x$scale';
          for (final few in [false, true]) {
            for (final start in few ? [0] : [0, 4]) {
              testWidgets(
                '$at ${few ? 'three tabs' : 'seven tabs'} from $start: nothing cut that fits, the active tab is brought to the middle and is on screen',
                (tester) async {
                  final labels =
                      few
                          ? (lang == 'ar' ? _fewAr : _fewEn)
                          : (lang == 'ar' ? _ar : _en);
                  late TabController c;
                  tester.view.physicalSize = Size(width, 800);
                  tester.view.devicePixelRatio = 1.0;
                  addTearDown(tester.view.reset);
                  await tester.pumpWidget(
                    ScreenUtilInit(
                      designSize: const Size(375, 812),
                      builder:
                          (_, __) => RepaintBoundary(
                            key: _shotKey,
                            child: MaterialApp(
                              theme: LightTheme.theme,
                              builder:
                                  (context, child) => Directionality(
                                    textDirection:
                                        lang == 'ar'
                                            ? TextDirection.rtl
                                            : TextDirection.ltr,
                                    child: MediaQuery(
                                      data: MediaQuery.of(context).copyWith(
                                        textScaler: TextScaler.linear(scale),
                                      ),
                                      child: child!,
                                    ),
                                  ),
                              home: _Host(
                                bar: bar,
                                labels: labels,
                                initial: start,
                                onController: (x) => c = x,
                              ),
                            ),
                          ),
                    ),
                  );
                  await tester.pumpAndSettle();
                  expect(tester.takeException(), isNull);

                  Finder labelFinder(int i) => find.descendant(
                    of: find.byType(TabBar),
                    matching: find.text(labels[i]),
                  );
                  Rect rectOf(int i) => tester.getRect(labelFinder(i));

                  double drawnSize(int i) {
                    final p = tester.renderObject<RenderParagraph>(
                      labelFinder(i),
                    );
                    return p.text.style?.fontSize ??
                        DefaultTextStyle.of(
                          tester.element(labelFinder(i)),
                        ).style.fontSize ??
                        0;
                  }

                  for (var i = 0; i < labels.length; i++) {
                    expect(
                      drawnSize(i),
                      greaterThanOrEqualTo(12),
                      reason: 'tab $i is drawn at ${drawnSize(i)}',
                    );
                  }

                  if (start != 0) {
                    final r0 = rectOf(start);
                    expect(
                      r0.left,
                      greaterThanOrEqualTo(-0.01),
                      reason: 'opened on $start: $r0 off the left edge',
                    );
                    expect(
                      r0.right,
                      lessThanOrEqualTo(width + 0.01),
                      reason: 'opened on $start: $r0 off the right edge',
                    );
                  }

                  final scroller = tester.state<ScrollableState>(
                    find.descendant(
                      of: find.byType(TabBar),
                      matching: find.byType(Scrollable),
                    ),
                  );
                  final bool scrolls = scroller.position.maxScrollExtent > 0.5;
                  if (start != 0 && scrolls) {
                    final pos = scroller.position;
                    final bool atEdge =
                        pos.pixels <= pos.minScrollExtent + 2 ||
                        pos.pixels >= pos.maxScrollExtent - 2;
                    if (!atEdge) {
                      expect(
                        (rectOf(start).center.dx - width / 2).abs(),
                        lessThan(width * 0.12),
                        reason: 'opened on $start: not in the middle',
                      );
                    }
                  }
                  if (few) {
                    expect(
                      scrolls,
                      isFalse,
                      reason:
                          'three short tabs fit and the row must not need a scroll',
                    );
                  }
                  if (!scrolls) {
                    for (var i = 0; i < labels.length; i++) {
                      final r = rectOf(i);
                      expect(
                        r.left,
                        greaterThanOrEqualTo(-0.01),
                        reason: 'tab $i $r cut though the row fits',
                      );
                      expect(
                        r.right,
                        lessThanOrEqualTo(width + 0.01),
                        reason: 'tab $i $r cut though the row fits',
                      );
                    }
                  }

                  final dir = Platform.environment['HEADER_TABS_SHOTS_DIR'];
                  Future<void> shot(String name) async {
                    if (dir == null) return;
                    await tester.runAsync(() async {
                      final b = tester.renderObject<RenderRepaintBoundary>(
                        find.byKey(_shotKey),
                      );
                      final img = await b.toImage(pixelRatio: 2);
                      final bytes = await img.toByteData(
                        format: ui.ImageByteFormat.png,
                      );
                      Directory(dir).createSync(recursive: true);
                      File(
                        '$dir/${bar.name}_${width.toInt()}_${lang}_x${scale}_${few ? 'few' : 'many'}_$name.png',
                      ).writeAsBytesSync(bytes!.buffer.asUint8List());
                    });
                  }

                  await shot('open$start');
                  for (final i
                      in few ? [2, 0, 1] : [labels.length - 1, 3, 0, 5]) {
                    c.animateTo(i);
                    await tester.pumpAndSettle();
                    await shot('tab$i');
                    final r = rectOf(i);
                    expect(
                      r.left,
                      greaterThanOrEqualTo(-0.01),
                      reason: 'tab $i $r off the left edge',
                    );
                    expect(
                      r.right,
                      lessThanOrEqualTo(width + 0.01),
                      reason: 'tab $i $r off the right edge',
                    );
                    if (scrolls) {
                      final pos = scroller.position;
                      final bool atEdge =
                          pos.pixels <= pos.minScrollExtent + 2 ||
                          pos.pixels >= pos.maxScrollExtent - 2;
                      if (!atEdge) {
                        expect(
                          (r.center.dx - width / 2).abs(),
                          lessThan(width * 0.12),
                          reason: 'tab $i $r not in the middle',
                        );
                      }
                    }
                  }

                  await tester.drag(
                    find.byType(TabBarView),
                    Offset(lang == 'ar' ? 300 : -300, 0),
                  );
                  await tester.pumpAndSettle();
                  final r = rectOf(c.index);
                  expect(
                    r.left,
                    greaterThanOrEqualTo(-0.01),
                    reason: 'swiped to ${c.index}: $r',
                  );
                  expect(
                    r.right,
                    lessThanOrEqualTo(width + 0.01),
                    reason: 'swiped to ${c.index}: $r',
                  );
                  expect(tester.takeException(), isNull);
                },
              );
            }
          }
        }
      }
    }
  }
}

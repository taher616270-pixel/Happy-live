import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// The line under the selected tab touched the descenders of the Arabic letters (the tail of ق and ر and ي of "فقاعات الدردشة"): under 1 dp from the
/// ink in the store and none in the bag, against 5 dp for the English labels. This draws the real glyphs (Noto Sans Arabic, regular and bold, the Arabic
/// font of Android, kept in test/fixtures/fonts; the repo's own font has none), finds the line and the lowest ink of the other labels in the pixels, and holds the gap to [_minGap] dp in
/// Arabic and in English, for the three bars the kit has: the header bar, the underline bar and the underline bar with the line a screen hands it.
/// The same test pins the first tab: in the right-to-left reading the first letter of "مركز" is whole and [AppHeaderTabBar.startInset] from the edge.
/// With TAB_SHOTS_DIR set it also writes the bars as pictures (TAB_SHOTS_TAG: before / after).

const double _minGap = 3;
const double _scale = 4;

const _fonts = {
  'NotoProbe': 'test/fixtures/fonts/NotoSansArabic-Regular.ttf',
  'NotoBoldProbe': 'test/fixtures/fonts/NotoSansArabic-Bold.ttf',
};

Future<void> _loadFonts() async {
  for (final e in _fonts.entries) {
    final l = FontLoader(e.key)..addFont(Future.value(ByteData.view(File(e.value).readAsBytesSync().buffer)));
    await l.load();
  }
}

const _arabic = ['فقاعات الدردشة', 'إطار الملف الشخصي', 'المتجر', 'ترتيب الأسبوع'];
const _english = ['Chat bubbles', 'Profile frame', 'Center', 'Weekly rank'];

enum _Bar { header, underline, handedLine }

class _Host extends StatefulWidget {
  const _Host({required this.boundary, required this.bar, required this.selected, required this.labels, required this.startInset});
  final GlobalKey boundary;
  final _Bar bar;
  final String selected;
  final List<String> labels;
  final double? startInset;

  @override
  State<_Host> createState() => _HostState();
}

class _HostState extends State<_Host> with SingleTickerProviderStateMixin {
  late final List<String> all = [widget.selected, ...widget.labels];
  late final TabController c = TabController(length: all.length, vsync: this);

  @override
  void dispose() {
    c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final Widget bar = switch (widget.bar) {
      _Bar.header => AppHeaderTabBar(
          controller: c,
          color: Colors.black,
          startInset: widget.startInset ?? AppSpace.lg,
          tabs: [for (final l in all) AppHeaderTab(label: l)],
        ),
      _Bar.underline => AppTabBar(controller: c, isScrollable: true, labels: all),
      _Bar.handedLine => AppTabBar(
          controller: c,
          isScrollable: true,
          indicator: AppTabIndicator(
            radius: AppRadius.full.r,
            indicatorSize: AppTabIndicatorSize.normal,
            indicatorHeight: 3,
            indicatorWidth: 35.w,
            indicatorColor: Colors.black,
          ),
          tabs: [for (final l in all) Padding(padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w), child: Text(l))],
        ),
    };
    return Scaffold(
      backgroundColor: Colors.white,
      body: Align(alignment: Alignment.topCenter, child: RepaintBoundary(key: widget.boundary, child: ColoredBox(color: Colors.white, child: bar))),
    );
  }
}

class _Reading {
  _Reading(this.gapDp, this.inkRight, this.inkLeft);
  final double gapDp;
  final double inkRight;
  final double inkLeft;
}

Future<_Reading> _read(WidgetTester tester, TextDirection dir, String family, _Bar bar, List<String> labels,
    {String selected = 'VIP', double? startInset, String? shot}) async {
  addTearDown(() => AppThemeMode.setForTest(null));
  AppThemeMode.setForTest(ThemeChoice.light);
  // the screen of the design (375x812): `.h` is the height of the screen over 812, so a shorter one would shrink every dp in the bar
  tester.view.physicalSize = const Size(375, 812);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final key = GlobalKey();
  await tester.pumpWidget(ScreenUtilInit(
    designSize: const Size(375, 812),
    builder: (_, __) => MaterialApp(
      debugShowCheckedModeBanner: false,
      theme: ThemeData(fontFamily: family),
      builder: (c, w) => Directionality(textDirection: dir, child: w!),
      home: _Host(boundary: key, bar: bar, selected: selected, labels: labels, startInset: startInset),
    ),
  ));
  await tester.pumpAndSettle();

  final Rect barBox = tester.getRect(find.byKey(key));
  Rect inBar(Rect r) => r.shift(-barBox.topLeft);
  final Rect barRect = Rect.fromLTWH(0, 0, barBox.width, barBox.height);
  final Rect selectedRect = inBar(tester.getRect(find.text(selected)));
  final others = [for (final l in labels) inBar(tester.getRect(find.text(l)))];

  late final ByteData data;
  late final int w;
  await tester.runAsync(() async {
    final boundary = key.currentContext!.findRenderObject()! as RenderRepaintBoundary;
    final ui.Image img = await boundary.toImage(pixelRatio: _scale);
    w = img.width;
    data = (await img.toByteData(format: ui.ImageByteFormat.rawRgba))!;
    if (shot != null) {
      final png = (await img.toByteData(format: ui.ImageByteFormat.png))!;
      File(shot).writeAsBytesSync(png.buffer.asUint8List());
    }
  });

  bool ink(int x, int y) {
    final i = (y * w + x) * 4;
    final lum = 0.299 * data.getUint8(i) + 0.587 * data.getUint8(i + 1) + 0.114 * data.getUint8(i + 2);
    return lum < 175;
  }

  // the line: the lowest run of ink in the middle column of the selected label, from the bottom of the bar up
  final int col = (selectedRect.center.dx * _scale).round();
  int y = (barRect.bottom * _scale).round() - 1;
  while (y > 0 && !ink(col, y)) {
    y--;
  }
  while (y > 0 && ink(col, y - 1)) {
    y--;
  }
  final double lineTop = y / _scale;

  // the lowest ink of the other labels (the divider under the bar is lighter than the threshold)
  double lowest = 0;
  for (final r in others) {
    for (int x = (r.left * _scale).round().clamp(0, w); x < (r.right * _scale).round().clamp(0, w); x++) {
      for (int yy = (barRect.top * _scale).round(); yy < (barRect.bottom * _scale).round(); yy++) {
        if (ink(x, yy) && yy / _scale > lowest && yy / _scale < lineTop + 1) lowest = yy / _scale;
      }
    }
  }
  // the ink nearest to the two screen edges, in dp (above the line, so the line itself does not count)
  double left = 375, right = 0;
  for (int x = 0; x < w; x++) {
    for (int yy = (barRect.top * _scale).round(); yy < (lineTop * _scale).round() - 1; yy++) {
      if (ink(x, yy)) {
        if (x / _scale < left) left = x / _scale;
        if (x / _scale > right) right = x / _scale;
        break;
      }
    }
  }
  return _Reading(lineTop - lowest, right, left);
}

void main() {
  final out = Platform.environment['TAB_SHOTS_DIR'];
  final tag = Platform.environment['TAB_SHOTS_TAG'] ?? 'shot';

  setUpAll(() async {
    TestWidgetsFlutterBinding.ensureInitialized();
    await _loadFonts();
    if (out != null && out.isNotEmpty) Directory(out).createSync(recursive: true);
  });

  for (final family in _fonts.keys) {
    for (final bar in _Bar.values) {
      for (final ar in [true, false]) {
        testWidgets('the line under the tab clears the ink by $_minGap dp: ${bar.name}, ${ar ? 'Arabic' : 'English'}, $family', (tester) async {
          final shot = out != null && out.isNotEmpty && family == 'NotoProbe' ? '$out/${tag}_${bar.name}_${ar ? 'ar' : 'en'}.png' : null;
          final r = await _read(tester, ar ? TextDirection.rtl : TextDirection.ltr, family, bar, ar ? _arabic : _english, shot: shot);
          if (out != null && out.isNotEmpty) {
            File('$out/${tag}_gaps.txt').writeAsStringSync('${bar.name} ${ar ? 'Arabic' : 'English'} $family: ${r.gapDp} dp\n', mode: FileMode.append);
          }
          expect(r.gapDp, greaterThanOrEqualTo(_minGap), reason: '${bar.name} ${ar ? 'Arabic' : 'English'} in $family: ${r.gapDp} dp between the ink and the line');
        });
      }
    }
  }

  for (final family in _fonts.keys) {
    testWidgets('the first tab of the header bar is whole and 16 dp from the start edge, right to left: "مركز" ($family)', (tester) async {
      final shot = out != null && out.isNotEmpty && family == 'NotoProbe' ? '$out/${tag}_first_tab_ar.png' : null;
      final r = await _read(tester, TextDirection.rtl, family, _Bar.header, _arabic, selected: 'مركز', shot: shot);
      final fromEdge = 375 - r.inkRight;
      expect(fromEdge, greaterThanOrEqualTo(15), reason: 'the ink of the first tab ends $fromEdge dp from the right edge');
      expect(fromEdge, lessThan(40));
    });
  }

  testWidgets('with no start inset the first Arabic letter sits on the edge (what the inset is for)', (tester) async {
    final r = await _read(tester, TextDirection.rtl, 'NotoProbe', _Bar.header, _arabic, selected: 'مركز', startInset: 0,
        shot: out != null && out.isNotEmpty ? '$out/${tag}_first_tab_ar_no_inset.png' : null);
    expect(375 - r.inkRight, lessThan(4), reason: 'without the inset the first tab is ${375 - r.inkRight} dp from the edge');
  });
}

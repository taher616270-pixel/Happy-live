import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// A caller of `AppTextField.styled` that asks for no border (`border: InputBorder.none`, the way the room and the live message boxes, the live
/// title, the PK search, the channel post editor and the moment composer do) must get none. The app theme gives the idle field and the focused field
/// an edge, and an `InputDecoration` takes the theme's value for every border the caller did not name, so `border: InputBorder.none` alone left a
/// ring and a rounded outline on a field that sits inside a box of its own. What it gets is the theme's outline without its line, so the fill of a field
/// keeps the shape the theme gives it: the white message boxes of a room fill their field inside a white box with rounded corners, and a bare
/// `InputBorder.none` paints that fill as a plain rectangle over the corners of the box.
///
/// The pixel tests look at what is painted, not at the decoration. A field that takes focus draws its ring through an animation of 167 ms that starts
/// at the frame after the one that gave it focus, so a frame of 300 ms right after the focus is still the idle edge: [_focus] gives it the two frames.
class _Pixels {
  _Pixels(this.bytes, this.width);

  final ByteData bytes;
  final int width;

  List<int> at(int x, int y) {
    final i = (y * width + x) * 4;
    return [bytes.getUint8(i), bytes.getUint8(i + 1), bytes.getUint8(i + 2)];
  }
}

List<int> _rgb(Color c) => [(c.r * 255).round(), (c.g * 255).round(), (c.b * 255).round()];

bool _near(List<int> a, List<int> b, [int tolerance = 2]) => [for (var i = 0; i < 3; i++) (a[i] - b[i]).abs() <= tolerance].every((x) => x);

void main() {
  Widget host(Widget field, GlobalKey boundary) => RepaintBoundary(
        key: boundary,
        child: ScreenUtilInit(
          designSize: const Size(375, 812),
          builder: (_, __) => MaterialApp(
            debugShowCheckedModeBanner: false,
            theme: LightTheme.theme,
            home: Scaffold(
              backgroundColor: ColorManager.scaffoldBg,
              body: Align(alignment: Alignment.topCenter, child: Padding(padding: const EdgeInsets.all(24), child: field)),
            ),
          ),
        ),
      );

  Future<void> setUpView(WidgetTester tester, ThemeChoice look) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    AppThemeMode.setForTest(look);
    tester.view.physicalSize = const Size(400, 300);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
  }

  InputDecoration decorationOf(WidgetTester tester) => tester.widget<InputDecorator>(find.byType(InputDecorator)).decoration;

  Future<_Pixels> capture(WidgetTester tester, GlobalKey boundary) async {
    late _Pixels pixels;
    await tester.runAsync(() async {
      final image = await (boundary.currentContext!.findRenderObject()! as RenderRepaintBoundary).toImage(pixelRatio: 1);
      pixels = _Pixels((await image.toByteData(format: ui.ImageByteFormat.rawRgba))!, image.width);
    });
    return pixels;
  }

  /// The pixels of the frame around [rect], 3 px wide on each side of its edge, that are not the page: where the theme's outline and ring would be.
  List<String> edgePixels(_Pixels pixels, Rect rect) {
    final page = _rgb(ColorManager.scaffoldBg);
    final marked = <String>[];
    for (var y = rect.top.floor() - 3; y <= rect.bottom.ceil() + 3; y++) {
      for (var x = rect.left.floor() - 3; x <= rect.right.ceil() + 3; x++) {
        final inFrame = x < rect.left + 3 || x > rect.right - 3 || y < rect.top + 3 || y > rect.bottom - 3;
        if (!inFrame) continue;
        final c = pixels.at(x, y);
        if (!_near(c, page)) marked.add('$x,$y=#${c.map((v) => v.toRadixString(16).padLeft(2, '0')).join()}');
      }
    }
    return marked;
  }

  /// Gives [node] focus and runs the frames its ring needs to be painted in full: the one that gives it, one that starts the animation, and one after it.
  Future<void> focus(WidgetTester tester, FocusNode node) async {
    node.requestFocus();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 20));
    await tester.pump(const Duration(milliseconds: 250));
  }

  /// The colour of the edge at the middle of the top of [rect]: the pixel of the stroke that is the most unlike the page.
  List<int> topEdgeColour(_Pixels pixels, Rect rect) {
    final page = _rgb(ColorManager.scaffoldBg);
    final x = rect.center.dx.toInt();
    var best = pixels.at(x, rect.top.toInt());
    var gap = -1;
    for (var y = rect.top.toInt() - 1; y <= rect.top.toInt() + 2; y++) {
      final c = pixels.at(x, y);
      final g = [for (var i = 0; i < 3; i++) (c[i] - page[i]).abs()].reduce((a, b) => a + b);
      if (g > gap) {
        gap = g;
        best = c;
      }
    }
    return best;
  }

  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    testWidgets('border: InputBorder.none has no line idle and none focused under the app theme (${look.name})', (tester) async {
      await setUpView(tester, look);
      await tester.pumpWidget(host(AppTextField.styled('', border: InputBorder.none, contentPadding: EdgeInsets.zero), GlobalKey()));
      final d = decorationOf(tester);
      final themed = LightTheme.theme.inputDecorationTheme.enabledBorder! as OutlineInputBorder;
      for (final entry in {'idle': d.enabledBorder, 'focused': d.focusedBorder}.entries) {
        expect(entry.value?.borderSide.style, BorderStyle.none, reason: '${entry.key}: the theme must not draw a line the caller did not ask for');
        expect(entry.value, isA<OutlineInputBorder>(), reason: '${entry.key}: the shape of the theme is kept for the fill');
        expect((entry.value! as OutlineInputBorder).borderRadius, themed.borderRadius, reason: '${entry.key}: the same corners as the field of the theme');
      }
    });

    testWidgets('a white fill in a white box with rounded corners leaves the corners round (${look.name})', (tester) async {
      await setUpView(tester, look);
      final boundary = GlobalKey();
      const box = ValueKey('box');
      await tester.pumpWidget(host(
        Container(
          key: box,
          constraints: const BoxConstraints(minHeight: 78),
          decoration: BoxDecoration(color: const Color(0xFFFFFFFF), borderRadius: BorderRadius.circular(AppRadius.lg)),
          child: AppTextField.styled('', border: InputBorder.none, fillColor: const Color(0xFFFFFFFF), contentPadding: const EdgeInsets.only(left: 8, right: 8, bottom: 4)),
        ),
        boundary,
      ));
      final rect = tester.getRect(find.byKey(box));
      final pixels = await capture(tester, boundary);
      for (final corner in {'top left': Offset(rect.left + 1, rect.top + 1), 'bottom right': Offset(rect.right - 2, rect.bottom - 2)}.entries) {
        expect(pixels.at(corner.value.dx.toInt(), corner.value.dy.toInt()), _rgb(ColorManager.scaffoldBg),
            reason: 'the ${corner.key} corner of the box is the page, not a corner of the fill of the field');
      }
    });

    testWidgets('nothing is painted around a field that asked for none, idle or focused (${look.name})', (tester) async {
      await setUpView(tester, look);
      final boundary = GlobalKey();
      final node = FocusNode();
      addTearDown(node.dispose);
      await tester.pumpWidget(host(
        AppTextField.styled('', focusNode: node, border: InputBorder.none, contentPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14)),
        boundary,
      ));
      final rect = tester.getRect(find.byType(TextFormField));
      expect(edgePixels(await capture(tester, boundary), rect), isEmpty, reason: 'idle: pixels of an edge on a field that asked for none (rect $rect)');
      await focus(tester, node);
      expect(node.hasFocus, isTrue);
      expect(edgePixels(await capture(tester, boundary), rect), isEmpty, reason: 'focused: pixels of a ring on a field that asked for none');
    });

    testWidgets('while a field that names no border does paint its edge idle and its ring focused, so the scan above can see them (${look.name})', (tester) async {
      await setUpView(tester, look);
      final boundary = GlobalKey();
      final node = FocusNode();
      addTearDown(node.dispose);
      await tester.pumpWidget(host(
        AppTextField.styled('', focusNode: node, contentPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14)),
        boundary,
      ));
      final rect = tester.getRect(find.byType(TextFormField));
      final idle = await capture(tester, boundary);
      expect(edgePixels(idle, rect), isNotEmpty, reason: 'the theme draws an edge on an idle field');
      expect(_near(topEdgeColour(idle, rect), _rgb(AppRole.borderStrong), 3), isTrue, reason: 'it is the strong border: ${topEdgeColour(idle, rect)}');
      await focus(tester, node);
      final focused = await capture(tester, boundary);
      expect(_near(topEdgeColour(focused, rect), _rgb(AppRole.focusRing), 3), isTrue, reason: 'and the focus ring once the field has focus: ${topEdgeColour(focused, rect)}');
    });
  }

  testWidgets('a field that names no border still takes the edge and the ring of the app theme', (tester) async {
    await setUpView(tester, ThemeChoice.light);
    await tester.pumpWidget(host(AppTextField.styled('x'), GlobalKey()));
    final d = decorationOf(tester);
    expect(d.enabledBorder?.borderSide.style, BorderStyle.solid);
    expect(d.focusedBorder?.borderSide.style, BorderStyle.solid);
  });

  testWidgets('a border the caller names for a state wins over the "none" it asked for', (tester) async {
    await setUpView(tester, ThemeChoice.light);
    const underline = UnderlineInputBorder(borderSide: BorderSide(width: 2));
    await tester.pumpWidget(host(
      AppTextField.styled('x', border: InputBorder.none, enabledBorder: underline, focusedBorder: underline),
      GlobalKey(),
    ));
    final d = decorationOf(tester);
    expect(d.enabledBorder, underline);
    expect(d.focusedBorder, underline);
  });

  testWidgets('a border that is not "none" does not turn the other states off', (tester) async {
    await setUpView(tester, ThemeChoice.light);
    await tester.pumpWidget(host(AppTextField.styled('x', border: const UnderlineInputBorder()), GlobalKey()));
    final d = decorationOf(tester);
    expect(d.enabledBorder?.borderSide.style, BorderStyle.solid, reason: 'only InputBorder.none asks for no edge');
    expect(d.focusedBorder?.borderSide.style, BorderStyle.solid);
  });
}

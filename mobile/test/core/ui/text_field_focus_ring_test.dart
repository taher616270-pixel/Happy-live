import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import '../../support/golden_fonts.dart';
import 'identity_roles.dart';

/// The soft ring of a focused field and the red edge of a field with an error are drawn round the INPUT BOX, not round the whole TextFormField: the
/// field keeps a line under the box for a helper or an error (the kit draws that line itself, under the field), so a shadow round the whole field showed
/// as a filled strip under the box (green in a transfer, a doubled red edge in "not found"). Four states are held here as pictures
/// (idle, focused, error, focused with an error; light and dark) and as pixels: nothing but the page is under the box.
/// Make or renew the pictures with: flutter test test/core/ui/text_field_focus_ring_test.dart --update-goldens
const double _top = 24;

enum _State { idle, focused, error, focusedError }

Future<GlobalKey> _show(
  WidgetTester tester,
  _State state,
  FocusNode node, {
  String? helper,
}) async {
  tester.view.physicalSize = const Size(375, 812);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final key = GlobalKey();
  await tester.pumpWidget(
    ScreenUtilInit(
      designSize: const Size(375, 812),
      builder:
          (_, __) => MaterialApp(
            debugShowCheckedModeBanner: false,
            theme: goldenTheme(ThemeData(fontFamily: 'AppFont')),
            builder:
                (c, w) => Directionality(
                  textDirection: TextDirection.ltr,
                  child: DefaultTextStyle.merge(
                    style: const TextStyle(fontFamily: 'AppFont'),
                    child: w!,
                  ),
                ),
            home: Scaffold(
              backgroundColor: ColorManager.scaffoldBg,
              body: Align(
                alignment: Alignment.topLeft,
                child: SizedBox(
                  width: 375,
                  height: 200,
                  child: RepaintBoundary(
                    key: key,
                    child: ColoredBox(
                      color: ColorManager.scaffoldBg,
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(24, _top, 24, 24),
                        child: Align(
                          alignment: Alignment.topCenter,
                          child: AppTextField(
                            hint: 'Recipient ID',
                            focusNode: node,
                            helper: helper,
                            errorText:
                                state == _State.error ||
                                        state == _State.focusedError
                                    ? 'Not found'
                                    : null,
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
    ),
  );
  if (state == _State.focused || state == _State.focusedError) {
    node.requestFocus();
  }
  // the border animation starts on the frame the focus arrives: one frame to start it, then time to finish it
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 400));
  return key;
}

Future<ui.Image> _image(WidgetTester tester, GlobalKey key) async {
  final boundary =
      key.currentContext!.findRenderObject()! as RenderRepaintBoundary;
  return (await tester.runAsync(() => boundary.toImage()))!;
}

Future<Uint8List> _rgba(WidgetTester tester, ui.Image image) async =>
    (await tester.runAsync(() => image.toByteData()))!.buffer.asUint8List();

Color _pixel(Uint8List bytes, int width, int x, int y) {
  final i = (y * width + x) * 4;
  return Color.fromARGB(bytes[i + 3], bytes[i], bytes[i + 1], bytes[i + 2]);
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(() async {
    await loadGoldenFonts();
  });

  final roles = loadIdentities()['default']!;

  void install(ThemeChoice look) {
    PanelColors.install({'light': roles['light'], 'dark': roles['dark']});
    AppThemeMode.setForTest(look);
  }

  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    for (final state in _State.values) {
      testWidgets('field ${state.name} (${look.name})', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        install(look);
        final node = FocusNode();
        addTearDown(node.dispose);
        final key = await _show(tester, state, node);
        expect(
          node.hasFocus,
          state == _State.focused || state == _State.focusedError,
        );
        await expectLater(
          find.byKey(key),
          matchesGoldenFile(
            'goldens/text_field_focus_ring/${state.name}_${look.name}.png',
          ),
        );
      });
    }
  }

  /// The rows of the centre column that are the colour of the edge itself (one per edge of a 1.5 px line), and the last mark of any kind under the box.
  ({List<int> edgeRows, int lastMark}) scan(
    Uint8List bytes,
    int width,
    int x,
    Color edge,
    Color page,
    int until,
  ) {
    final edgeRows = <int>[];
    var lastMark = 0;
    for (var y = 0; y < until; y++) {
      final c = _pixel(bytes, width, x, y);
      if (c.toARGB32() == edge.toARGB32()) edgeRows.add(y);
      if (c.toARGB32() != page.toARGB32()) lastMark = y;
    }
    return (edgeRows: edgeRows, lastMark: lastMark);
  }

  forEveryIdentity(
    'the edge is one line round the input box and the ring hugs it: no strip under the box, no doubled edge (focused, error, both)',
    (tester, identity, look) async {
      for (final state in [_State.focused, _State.error, _State.focusedError]) {
        final node = FocusNode();
        final key = await _show(tester, state, node);
        final form = tester.getRect(find.byType(TextFormField));
        final image = await _image(tester, key);
        final bytes = await _rgba(tester, image);
        final hasError = state != _State.focused;
        final edge = hasError ? AppRole.danger : AppRole.focusRing;
        final ring = state == _State.focused;
        // two rows of the edge colour in the centre column: the top edge and the bottom edge. The foreground edge that was laid round the whole field added a
        // third and a fourth.
        final until = form.bottom.floor() + 3;
        final found = scan(
          bytes,
          image.width,
          form.center.dx.round(),
          edge,
          ColorManager.scaffoldBg,
          until,
        );
        expect(
          found.edgeRows,
          hasLength(2),
          reason:
              '${state.name}: the edge is one line at the top and one at the bottom of the box ($identity, ${look.name}): ${found.edgeRows}',
        );
        // under the bottom edge: the soft ring (3) of a focused field, and nothing of the edge or the page's own colour change after that
        expect(
          found.lastMark - found.edgeRows.last,
          lessThanOrEqualTo(ring ? 3 : 1),
          reason:
              '${state.name}: a mark under the box ($identity, ${look.name}), last mark ${found.lastMark}, edge ${found.edgeRows}',
        );
        node.dispose();
        await tester.pumpWidget(const SizedBox());
      }
    },
  );

  testWidgets(
    'the soft ring is there, round the box: 3 outside its edge, above and below (the control of the test above)',
    (tester) async {
      addTearDown(() => AppThemeMode.setForTest(null));
      install(ThemeChoice.light);
      final node = FocusNode();
      addTearDown(node.dispose);
      final key = await _show(tester, _State.focused, node);
      final image = await _image(tester, key);
      final bytes = await _rgba(tester, image);
      final form = tester.getRect(find.byType(TextFormField));
      final x = form.center.dx.round();
      final edge =
          scan(
            bytes,
            image.width,
            x,
            AppRole.focusRing,
            ColorManager.scaffoldBg,
            form.bottom.floor() + 3,
          ).edgeRows;
      final soft =
          Color.alphaBlend(
            AppRole.accentSoft,
            ColorManager.scaffoldBg,
          ).toARGB32();
      expect(
        _pixel(bytes, image.width, x, edge.first - 2).toARGB32(),
        soft,
        reason: 'above the box',
      );
      expect(
        _pixel(bytes, image.width, x, edge.last + 2).toARGB32(),
        soft,
        reason: 'below the box',
      );
      expect(
        _pixel(bytes, image.width, x, edge.last + 5).toARGB32(),
        ColorManager.scaffoldBg.toARGB32(),
        reason: 'and no more than 3',
      );
    },
  );

  testWidgets('an idle field has no ring and an error has no soft ring', (
    tester,
  ) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    install(ThemeChoice.light);
    for (final state in [_State.idle, _State.error]) {
      final node = FocusNode();
      final key = await _show(tester, state, node);
      final image = await _image(tester, key);
      final bytes = await _rgba(tester, image);
      final form = tester.getRect(find.byType(TextFormField));
      expect(
        _pixel(
          bytes,
          image.width,
          form.center.dx.round(),
          (_top - 2).round(),
        ).toARGB32(),
        ColorManager.scaffoldBg.toARGB32(),
        reason: state.name,
      );
      node.dispose();
      await tester.pumpWidget(const SizedBox());
    }
  });
}

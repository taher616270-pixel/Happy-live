import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

Widget _screen({required TextDirection dir, required ThemeMode mode, VoidCallback? onPhoto, VoidCallback? onCover}) =>
    ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        themeMode: mode,
        theme: ThemeData.light(),
        darkTheme: ThemeData.dark(),
        builder: (c, w) => Directionality(textDirection: dir, child: w!),
        home: Scaffold(
          body: SingleChildScrollView(
            padding: const EdgeInsets.all(AppSpace.lg),
            child: Column(children: [
              AppPhotoEditor(semanticLabel: 'photo', onTap: onPhoto, child: const ColoredBox(color: Colors.grey)),
              AppCoverEditor(label: 'cover', onTap: onCover),
              const AppSection(children: [
                AppListRow(title: 'Name', value: 'Ahmed', onTap: _noop),
                AppListRow(title: 'Bio', value: 'A very long bio that must be cut with an ellipsis and never overflow the row at all', onTap: _noop),
              ]),
            ]),
          ),
        ),
      ),
    );

void _noop() {}

void main() {
  for (final dir in TextDirection.values) {
    for (final mode in ThemeMode.values.where((m) => m != ThemeMode.system)) {
      testWidgets('edit screen kit pieces: $dir $mode at 360 width, no overflow', (t) async {
        await t.binding.setSurfaceSize(const Size(360, 700));
        var photo = 0, cover = 0;
        await t.pumpWidget(_screen(dir: dir, mode: mode, onPhoto: () => photo++, onCover: () => cover++));
        expect(t.takeException(), isNull);
        await t.tap(find.bySemanticsLabel('photo'));
        await t.tap(find.text('cover'));
        expect((photo, cover), (1, 1));
        expect(find.text('Name'), findsOneWidget);
        expect(find.byType(AppDivider), findsOneWidget);
        await t.binding.setSurfaceSize(null);
      });
    }
  }

  testWidgets('options sheet runs the picked action after closing', (t) async {
    var picked = 0;
    await t.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        home: Builder(
          builder: (c) => TextButton(
            onPressed: () => showAppOptionsSheet(c, options: [
              AppSheetOption(icon: Icons.photo_camera, label: 'cam', onTap: () => picked++),
            ]),
            child: const Text('open'),
          ),
        ),
      ),
    ));
    await t.tap(find.text('open'));
    await t.pumpAndSettle();
    await t.tap(find.text('cam'));
    await t.pumpAndSettle();
    expect(picked, 1);
    expect(find.text('cam'), findsNothing);
  });
}

import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// The fonts a golden is drawn with, the same on every machine: the app's own NotoSans (assets/fonts/app), Noto Sans Arabic from
/// test/fixtures/fonts (SIL OFL, kept for tests only: the app does not ship it), and the icon font of the Flutter SDK the test runs under
/// (FLUTTER_ROOT, set by `flutter test`). Nothing is read from the machine's own font folders.
/// [icons] false leaves the icon font out: a test that draws no Material icon needs no Flutter SDK font file (it also runs where FLUTTER_ROOT's cache has none).
Future<void> loadGoldenFonts({bool icons = true}) async {
  Future<void> load(String family, List<String> paths) async {
    final loader = FontLoader(family);
    for (final path in paths) {
      final file = File(path);
      if (!file.existsSync()) throw StateError('font file missing: $path');
      loader.addFont(Future.value(ByteData.view(Uint8List.fromList(file.readAsBytesSync()).buffer)));
    }
    await loader.load();
  }

  const latin = ['assets/fonts/app/NotoSans-Regular.ttf', 'assets/fonts/app/NotoSans-Medium.ttf', 'assets/fonts/app/NotoSans-Bold.ttf'];
  await load('AppFont', latin);
  await load('Roboto', latin);
  await load('NotoSansArabic', ['test/fixtures/fonts/NotoSansArabic-Regular.ttf', 'test/fixtures/fonts/NotoSansArabic-Bold.ttf']);
  // TextWidget names `sans-serif` as the fallback of every text (the platform's own sans, which has Arabic on a phone): here that family is the same Noto Sans
  // Arabic, so Arabic words are drawn and measured instead of boxes
  await load('sans-serif', ['test/fixtures/fonts/NotoSansArabic-Regular.ttf', 'test/fixtures/fonts/NotoSansArabic-Bold.ttf']);
  if (!icons) return;
  final sdk = Platform.environment['FLUTTER_ROOT'];
  if (sdk == null || sdk.isEmpty) throw StateError('FLUTTER_ROOT is not set: the icon font cannot be found');
  await load('MaterialIcons', ['$sdk/bin/cache/artifacts/material_fonts/materialicons-regular.otf']);
}

/// [base] with Arabic letters falling back to the fixture font: the Latin fonts have none, so without this an Arabic label is boxes.
ThemeData goldenTheme(ThemeData base) => base.copyWith(
      textTheme: base.textTheme.apply(fontFamilyFallback: const ['NotoSansArabic']),
      primaryTextTheme: base.primaryTextTheme.apply(fontFamilyFallback: const ['NotoSansArabic']),
    );

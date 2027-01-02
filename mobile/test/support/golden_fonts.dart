import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

Future<void> _load(String family, String path) async {
  final file = File(path);
  if (!file.existsSync()) return;
  final loader = FontLoader(family)
    ..addFont(Future.value(ByteData.view(file.readAsBytesSync().buffer)));
  await loader.load();
}

/// Loads the app's bundled font under the names golden tests use.
Future<void> loadGoldenFonts() async {
  await _load('AppFont', 'assets/fonts/app/NotoSans-Regular.ttf');
  await _load('NotoSansArabic', 'assets/fonts/app/NotoSans-Regular.ttf');
}

ThemeData goldenTheme(ThemeData theme) => theme.copyWith(
      textTheme: theme.textTheme.apply(fontFamily: 'AppFont'),
    );

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/constants/theme/light_theme.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';

import 'conversation_kit_helpers.dart';

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  forEveryLook('the app theme bar is never black-with-dark-ink: its ink reads 3:1 on its fill', (tester, look) async {
    await tester.pumpWidget(kitHost(const SizedBox()));
    final theme = LightTheme.theme;
    final bar = theme.appBarTheme;
    expect(bar.backgroundColor, isNot(const Color(0xFF000000)));
    expect(contrast(bar.foregroundColor!, bar.backgroundColor!), greaterThanOrEqualTo(3.0));
    expect(contrast(bar.iconTheme!.color!, bar.backgroundColor!), greaterThanOrEqualTo(3.0));
  });
}

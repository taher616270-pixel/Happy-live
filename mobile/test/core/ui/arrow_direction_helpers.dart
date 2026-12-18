import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// Which way an arrow icon is DRAWN, as opposed to which glyph it names. The arrows and chevrons of Material are `matchTextDirection`
/// glyphs: [Icon] mirrors them by itself under an RTL [Directionality] (it wraps the glyph in a [Transform]). A widget that also picks the
/// glyph by the reading direction mirrors it twice and the arrow is drawn backwards (the row chevrons of the menu pointed at the text in
/// Arabic). So a test cannot look at the glyph: it asks which way the glyph points in LTR and whether [Icon] flipped it.
final _glyphsPointingRight = <IconData>[
  Icons.arrow_forward_ios,
  Icons.arrow_forward,
  Icons.chevron_right,
  Icons.chevron_right_rounded,
  Icons.keyboard_arrow_right,
];

final _glyphsPointingLeft = <IconData>[
  Icons.arrow_back_ios,
  Icons.arrow_back,
  Icons.chevron_left,
  Icons.chevron_left_rounded,
  Icons.keyboard_arrow_left,
];

/// True when the [Icon] found by [icon] is drawn pointing right, false when it is drawn pointing left.
bool arrowIsDrawnPointingRight(WidgetTester tester, Finder icon) {
  final data = tester.widget<Icon>(icon).icon!;
  final bool glyphPointsRight;
  if (_glyphsPointingRight.any((g) => g == data)) {
    glyphPointsRight = true;
  } else if (_glyphsPointingLeft.any((g) => g == data)) {
    glyphPointsRight = false;
  } else {
    throw StateError('arrowIsDrawnPointingRight does not know the glyph $data: add it to the two tables of arrow_direction_helpers.dart');
  }
  final mirrored = find.descendant(of: icon, matching: find.byType(Transform)).evaluate().isNotEmpty;
  return glyphPointsRight != mirrored;
}

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/utils/methods.dart' show parseValue;

/// Every model reads its coins/diamonds/points through parseValue<int>. A
/// decimal column reaches the app as "100000000000.00" and a PHP float as
/// 1.0E+11 or 100000000000.0; int.tryParse read all of them as 0.
void main() {
  test('parseValue<int> keeps 100 billion and 9e15 from every wire shape', () {
    for (final v in <Object>['100000000000', '100000000000.00', 100000000000.0, '1.0E+11']) {
      expect(parseValue<int>(v, -1), 100000000000, reason: '$v');
    }
    for (final v in <Object>[9000000000000000, 9000000000000000.0, '9000000000000000.00']) {
      expect(parseValue<int>(v, -1), 9000000000000000, reason: '$v');
    }
    expect(parseValue<int>('-100000000000.00', 0), -100000000000);
  });

  test('parseValue<int> still falls back on junk', () {
    expect(parseValue<int>('abc', 5), 5);
    expect(parseValue<int>(null, 5), 5);
  });
}

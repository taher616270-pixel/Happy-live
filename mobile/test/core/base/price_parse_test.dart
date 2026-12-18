import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/utils/price_parse.dart';

void main() {
  test('int, numeric string and double all read; a zero is free, not unknown', () {
    expect(parsePrice(10), 10);
    expect(parsePrice('1,200'), 1200);
    expect(parsePrice(0), 0);
    expect(parsePrice('0'), 0);
  });

  test('a fraction rounds up, so a price is never undercharged', () {
    expect(parsePrice(2.5), 3);
    expect(parsePrice('2.1'), 3);
  });

  test('anything unreadable or negative is unknown, never free', () {
    expect(parsePrice(null), isNull);
    expect(parsePrice('abc'), isNull);
    expect(parsePrice(-1), isNull);
    expect(parsePrice('-5'), isNull);
  });
}

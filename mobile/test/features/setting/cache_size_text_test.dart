import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/features/setting/presentation/cache_size_text.dart';

/// "74.0 KB" inside an Arabic screen must keep its number as written (left to right) next to its unit;
/// the unit is a translatable text, not a hard-coded suffix.
void main() {
  const lri = '\u2066', pdi = '\u2069';

  test('the number is isolated left-to-right and the unit follows it', () {
    expect(CacheSizeText.format(75776), '${lri}74.0$pdi ${StringManager.sizeUnitKb}');
    expect(CacheSizeText.format(12), '${lri}12$pdi ${StringManager.sizeUnitB}');
    expect(CacheSizeText.format(5 * 1024 * 1024), '${lri}5.0$pdi ${StringManager.sizeUnitMb}');
    expect(CacheSizeText.format(3 * 1024 * 1024 * 1024), '${lri}3.00$pdi ${StringManager.sizeUnitGb}');
  });

  test('the units are translation keys of their own, one each', () {
    final units = {
      StringManager.sizeUnitB,
      StringManager.sizeUnitKb,
      StringManager.sizeUnitMb,
      StringManager.sizeUnitGb,
    };
    expect(units, hasLength(4));
  });
}

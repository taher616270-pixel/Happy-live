import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/first_info_gate.dart';

void main() {
  test('the first-info place keys are the contract the features register under', () {
    expect(firstInfoPlace, 'first_info.screen');
    expect(firstInfoPrefillPlace, 'first_info.prefill');
  });
}

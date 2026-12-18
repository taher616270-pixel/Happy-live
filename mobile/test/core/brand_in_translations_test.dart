import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/core/translations/locale_keys.dart';

/// "Hi, welcome to {appName}" must read the app's name as the person sees it (`App Go`), while the
/// key the screen looks up (compiled with the build's own constant) still matches.
void main() {
  final bundle = <String, dynamic>{
    'Hi, welcome to {appName}': 'Welcome to {appName}',
    'Plain': 'No brand here',
  };

  test('the value carries the live brand, the key stays the one StringManager looks up', () {
    final out = LocaleKeys.withBrand(bundle, 'App Go');
    expect(out[StringManager.hiTemp], 'Welcome to App Go');
    expect(out['Plain'], 'No brand here');
  });

  test('a bundle without the token is returned as it is', () {
    final plain = <String, dynamic>{'a': 'b'};
    expect(identical(LocaleKeys.withBrand(plain, 'App Go'), plain), isTrue);
  });
}

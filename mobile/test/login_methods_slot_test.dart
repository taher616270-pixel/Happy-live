import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slots.dart';

/// The intro and login screens draw whatever the sign-in extensions register in
/// [loginMethods] and name none of them. With nothing registered they draw nothing.
void main() {
  tearDown(() {
    loginMethods.clear();
    AppFeatures.reset();
  });

  LoginMethodEntry entry(String id, int order,
          {bool oneTap = true, bool Function()? available}) =>
      LoginMethodEntry(
        id: id,
        order: order,
        feature: 'login_$id',
        iconAsset: 'assets/$id.png',
        titleKey: 'sign_in_$id',
        oneTap: oneTap,
        available: available,
        onTap: (_) {},
      );

  test('entries come back in order, whatever the registration order', () {
    loginMethods
      ..register(entry('google', 20))
      ..register(entry('phone', 10, oneTap: false));
    expect(visibleLoginMethods().map((e) => e.id), ['phone', 'google']);
  });

}

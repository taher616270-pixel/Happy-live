
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slots.dart';

/// The base's places for linking a sign-in to the account and for what a
/// provider already knows about the person. The screens that read them know no
/// provider; a feature fills them.
void main() {
  tearDown(() {
    AppFeatures.reset();
    accountBindEntries.clear();
    loginMethods.clear();
  });

  AccountBindEntry bind(String id, int order,
          {String? feature, bool bound = false}) =>
      AccountBindEntry(
        id: id,
        order: order,
        titleKey: id,
        iconAsset: '',
        isBound: () => bound,
        bind: (_) async => const AccountBindResult.done('ok'),
        feature: feature,
      );

  test('the account bind place is empty until a feature fills it, ordered, and follows the server switch', () {
    expect(accountBindEntries.visible(), isEmpty);
    accountBindEntries
      ..register(bind('b', 2, feature: 'x'))
      ..register(bind('a', 1));
    expect(accountBindEntries.visible().map((e) => e.id), ['a', 'b']);
    AppFeatures.applyFromJson({'x': {'enabled': false}});
    expect(accountBindEntries.visible().map((e) => e.id), ['a']);
  });

}


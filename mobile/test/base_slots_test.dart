import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slots.dart';

/// The base's places for features: every one starts empty (a base with no
/// features draws nothing), orders its entries, and drops the entries of a
/// feature the server closed.
void main() {
  tearDown(() {
    AppFeatures.reset();
    for (final r in [
      homeActions,
      profileMenuEntries,
      settingsEntries,
      userProfileSections,
      stripRenderers,
      stripGates,
      notificationRoutes,
    ]) {
      r.clear();
    }
  });

  Widget empty(BuildContext _) => const SizedBox.shrink();

  test('every place is empty until a feature registers', () {
    expect(homeActions.visible(), isEmpty);
    expect(profileMenuEntries.visible(), isEmpty);
    expect(settingsEntries.visible(), isEmpty);
    expect(userProfileSections.visible(), isEmpty);
    expect(stripRenderers.visible(), isEmpty);
    expect(stripGates.visible(), isEmpty);
    expect(notificationRoutes.visible(), isEmpty);
  });

  test('closing a feature removes its home action', () {
    homeActions
      ..register(HomeAction(
          id: 'a', order: 1, builder: empty, feature: 'feature_x'))
      ..register(HomeAction(
          id: 'b', order: 2, builder: empty, feature: 'feature_y'));
    AppFeatures.applyFromJson({'feature_x': {'enabled': false}});
    expect(homeActions.visible().map((a) => a.id), ['b']);
  });
}

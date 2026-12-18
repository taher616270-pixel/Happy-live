import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/viewer_effects.dart';

void main() {
  tearDown(ViewerEffects.clear);

  test('nobody provides: both are on, as for a viewer with no settings', () {
    expect(ViewerEffects.showEffects(), isTrue);
    expect(ViewerEffects.showAnnouncement(), isTrue);
  });

  test('after provide each one answers on its own; registering again replaces; clear turns both back on', () {
    ViewerEffects.provide(showEffects: () => true, showAnnouncement: () => false);
    expect(ViewerEffects.showEffects(), isTrue);
    expect(ViewerEffects.showAnnouncement(), isFalse);

    ViewerEffects.provide(showEffects: () => false, showAnnouncement: () => true);
    expect(ViewerEffects.showEffects(), isFalse);
    expect(ViewerEffects.showAnnouncement(), isTrue);

    ViewerEffects.clear();
    expect(ViewerEffects.showEffects(), isTrue);
    expect(ViewerEffects.showAnnouncement(), isTrue);
  });
}

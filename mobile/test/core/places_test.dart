import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/places.dart';

void main() {
  tearDown(() {
    Places.clear();
    AppFeatures.reset();
  });

  test('entries come back by order then id, per place', () {
    Places.register('area_a.actions', const PlaceEntry(id: 'b', order: 2));
    Places.register('area_a.actions', const PlaceEntry(id: 'a', order: 2));
    Places.register('area_a.actions', const PlaceEntry(id: 'c', order: 1));
    Places.register('area_b.actions', const PlaceEntry(id: 'z'));
    expect(Places.entries('area_a.actions').map((e) => e.id), ['c', 'a', 'b']);
    expect(Places.entries('area_b.actions').map((e) => e.id), ['z']);
  });
}

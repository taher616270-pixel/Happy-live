import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/places.dart';

/// The place another feature calls when it put something on or took it off outside the bag (it keeps no type of the bag):
/// `bag.wear_changed`, data `call` (no arguments). The bag re-reads what it loaded.
const String bagWearChangedPlace = 'bag.wear_changed';

/// "What the user wears changed": a counter the bag's bloc listens to; listeners re-read, the value means nothing.
class WearChanged {
  WearChanged._();

  static final ValueNotifier<int> changed = ValueNotifier<int>(0);

  static void notifyChanged() => changed.value++;
}

final PlaceEntry bagWearChangedEntry = PlaceEntry(id: 'inventory', feature: 'mall', data: {
  'call': (Map<String, Object?> args) async {
    WearChanged.notifyChanged();
    return const <String, Object?>{'ok': true};
  },
});

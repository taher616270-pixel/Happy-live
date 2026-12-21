import 'package:general/src/core/base/places.dart';

/// The tests' own `strip.queue` place: the shared banner queue is filled by another feature, which is not in this
/// tree.
abstract final class StripQueue {
  const StripQueue._();

  static void provide({required void Function(Map<String, dynamic> banner, String kind) enqueue}) {
    clear();
    Places.register('strip.queue', PlaceEntry(id: 'test', data: {'enqueue': enqueue, 'dismiss': () {}}));
  }

  static void clear() => Places.clear();
}

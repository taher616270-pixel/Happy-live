import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/places.dart';

/// Reads a value a feature keeps in a place it fills (`data[key]`), by the place's text key. With nobody in the place the
/// readers answer an empty value, so a screen that asks never has to know whether the feature is installed.
abstract final class PlaceValue {
  const PlaceValue._();

  /// A value that changes: `data[key]` is a ValueListenable<T?> the feature updates.
  static ValueListenable<T?> listenable<T>(String place, String key) {
    final all = Places.entries(place);
    if (all.isEmpty) return _Absent<T?>(null);
    return (all.first.get<ValueListenable<Object?>>(key) as ValueListenable<T?>?) ?? _Absent<T?>(null);
  }

  /// A list that changes: `data[key]` is a ValueListenable<List<T>>.
  static ValueListenable<List<T>> list<T>(String place, String key) {
    final all = Places.entries(place);
    if (all.isEmpty) return _Absent<List<T>>(const []);
    return (all.first.get<ValueListenable<Object?>>(key) as ValueListenable<List<T>>?) ?? _Absent<List<T>>(const []);
  }

  /// A value read now: `data[key]` is a function answering a map of plain values (empty without the feature).
  static Map<String, Object?> map(String place, String key) {
    final all = Places.entries(place);
    if (all.isEmpty) return const {};
    return all.first.get<Map<String, Object?> Function()>(key)?.call() ?? const {};
  }
}

/// What a reader gets while nobody fills the place: one fixed value, nothing to listen to.
class _Absent<T> implements ValueListenable<T> {
  const _Absent(this.value);

  @override
  final T value;

  @override
  void addListener(VoidCallback listener) {}

  @override
  void removeListener(VoidCallback listener) {}
}

import 'package:flutter/foundation.dart';

/// A [ValueNotifier] that only notifies listeners when the new value
/// differs from the old one, using [==]. This prevents redundant rebuilds
/// for primitive and [Equatable] types.
class EqualityValueNotifier<T> extends ValueNotifier<T> {
  EqualityValueNotifier(super.value);

  @override
  set value(T newValue) {
    if (newValue != super.value) {
      super.value = newValue;
    }
  }
}

/// A [ValueNotifier] specialised for [List] that uses [listEquals]
/// instead of reference equality.
class ListValueNotifier<T> extends ValueNotifier<List<T>> {
  ListValueNotifier(super.value);

  @override
  set value(List<T> newValue) {
    if (!listEquals(super.value, newValue)) {
      super.value = newValue;
    }
  }

  void clearAll() {
    if (super.value.isNotEmpty) {
      super.value = [];
    }
  }
}

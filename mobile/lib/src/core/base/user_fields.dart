import 'package:equatable/equatable.dart';

/// A field of a user that one feature owns (a rank, a badge, an id).
/// The base does not model it: it keeps the value the server sent under [key],
/// untouched, and the feature that owns the field reads it back with [of].
/// The feature declares its fields as constants next to its own code.
class UserField<T> {
  const UserField(this.key, this.parse);

  /// A field the server sends as an object: [from] builds the feature's type
  /// from it; anything else reads as absent.
  UserField.map(this.key, T Function(Map<String, dynamic> json) from)
      : parse = ((raw) => raw is Map<String, dynamic> ? from(raw) : null);

  /// The key in the server's user object, at its root.
  final String key;

  /// Turns the raw value into the feature's type; null when it is absent or not
  /// what the feature expects.
  final T? Function(Object? raw) parse;

  T? of(UserExtras extras) => parse(extras.raw(key));
}

/// The root keys of a user object that the base does not model, as the server
/// sent them. Same rule as the server's `UserPayload` extras: shallow, keyed at
/// the root, the later response wins per key, and a key a response does not
/// carry stays as it was (the feature is installed, the server just did not
/// repeat it).
class UserExtras extends Equatable {
  const UserExtras([this._values = const <String, Object?>{}]);

  static const UserExtras none = UserExtras();

  final Map<String, Object?> _values;

  Object? raw(String key) => _values[key];

  /// Every kept key as the server sent it, for a screen that hands a user's fields on to the sections features register.
  Map<String, Object?> get values => _values;

  bool has(String key) => _values.containsKey(key);

  /// The object under [key] (a nested map of the server's answer), null when it is absent or not one.
  Map<String, dynamic>? object(String key) {
    final value = _values[key];
    return value is Map ? Map<String, dynamic>.from(value) : null;
  }

  /// The value under [key] as a yes/no, [fallback] when it is absent or not one.
  bool flag(String key, [bool fallback = false]) {
    final value = _values[key];
    if (value is bool) return value;
    if (value is num) return value != 0;
    final text = '${value ?? ''}'.toLowerCase();
    if (text == 'true' || text == '1') return true;
    if (text == 'false' || text == '0') return false;
    return fallback;
  }

  /// The value under [key] as text, [fallback] when it is absent or null.
  String text(String key, [String fallback = '']) {
    final value = _values[key];
    return value == null ? fallback : '$value';
  }

  /// The value under [key] as a whole number, [fallback] when it is absent or not one.
  int integer(String key, [int fallback = 0]) {
    final value = _values[key];
    if (value is int) return value;
    return int.tryParse('${value ?? ''}') ?? fallback;
  }

  /// Takes every key of [response] that is not in [modeled] (the keys the base
  /// reads into typed fields), replacing what was held under the same key.
  UserExtras merge(Map<String, dynamic> response, Set<String> modeled) {
    Map<String, Object?>? next;
    response.forEach((key, value) {
      if (modeled.contains(key)) return;
      next ??= Map<String, Object?>.of(_values);
      next![key] = value;
    });
    return next == null ? this : UserExtras(Map<String, Object?>.unmodifiable(next!));
  }

  /// Replaces [key] with an already-parsed server-shaped value, for a feature
  /// that changes its own field after an action (after a purchase).
  UserExtras withValue(String key, Object? value) =>
      UserExtras(Map<String, Object?>.unmodifiable({..._values, key: value}));

  @override
  List<Object?> get props => [_values];
}

/// Readers for the plain shapes a user field comes in, so a feature does not
/// write its own.
abstract final class UserParsers {
  const UserParsers._();

  static String? text(Object? raw) => raw?.toString();

  static int? integer(Object? raw) =>
      raw is int ? raw : (raw == null ? null : int.tryParse('$raw'));

  static bool? flag(Object? raw) => raw is bool ? raw : null;

  /// A yes/no the server may send as a bool, `1`/`0` or `'1'`/`'0'`; null when absent.
  static bool? truthy(Object? raw) =>
      raw == null ? null : (raw is bool ? raw : raw == 1 || '$raw' == '1' || '$raw' == 'true');
}

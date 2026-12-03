import 'package:general/src/core/base/user_fields.dart';

/// How a user's ID is shown when they wear a chosen ID: the number, the picture and the value. The feature that sells IDs provides
/// the reader of the user's kept fields; without it the ID is plain.
class IdView {
  const IdView({this.number = 0, this.image = '', this.value = ''});

  static const IdView none = IdView();

  /// The number worn; 0 when none.
  final int number;

  /// The ID's picture; '' when none.
  final String image;

  /// The ID's value; '' when none.
  final String value;

  /// [number] as text, null when none (for the screens that take a text).
  String? get numberText => number == 0 ? null : '$number';
}

abstract final class IdViews {
  const IdViews._();

  static IdView Function(UserExtras extras) _reader = (_) => IdView.none;

  /// The feature that sells IDs gives the reader.
  static void provide(IdView Function(UserExtras extras) reader) => _reader = reader;

  static void clear() => _reader = (_) => IdView.none;

  static IdView of(UserExtras extras) => _reader(extras);
}

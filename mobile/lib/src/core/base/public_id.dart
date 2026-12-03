import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';

/// What a filler of [publicIdPlace] gets to draw a user's ID line itself.
class PublicIdLine {
  const PublicIdLine({
    required this.value,
    required this.extras,
    required this.lineStyle,
    required this.animate,
    this.plainColor,
    this.surface,
    this.inChip = false,
  });

  final String value;

  /// The kept fields of the user the ID belongs to.
  final UserExtras extras;

  /// Size, height and figures of the line, as the ordinary one is drawn.
  final TextStyle lineStyle;

  /// False in list rows and cards: no motion.
  final bool animate;

  /// The colour the caller wants for the ordinary line: its `plainColor`, else the colour of its `textStyle`; null when it gave none.
  final Color? plainColor;

  /// What the value sits on, when it is not the app's card surface.
  final Color? surface;

  /// True when the line is drawn inside an identity chip: the chip is the capsule, so the filler draws no capsule of its own.
  final bool inChip;
}

/// The place that names and draws a user's public ID. A filler's data: `identity` is a `String Function(UserExtras)` (the number
/// that names the user to others and to the server), `shown` is a `String Function(UserExtras)` (what the screens draw instead), `line`
/// is a `Widget? Function(PublicIdLine)` (the line drawn instead of the ordinary one). Nobody fills it: the ID is the account `id`.
const String publicIdPlace = 'user.public_id';

abstract final class PublicIds {
  const PublicIds._();

  static String _first(UserExtras extras, String key) {
    for (final entry in Places.entries(publicIdPlace)) {
      final read = entry.get<String Function(UserExtras)>(key);
      final value = read?.call(extras) ?? '';
      if (value.isNotEmpty) return value;
    }
    return '';
  }

  /// The number that names a user to other users and to the server.
  static String identity(UserExtras extras, int? id) {
    final value = _first(extras, 'identity');
    return value.isNotEmpty ? value : '${id ?? ''}';
  }

  /// What the screens draw as the user's ID.
  static String shown(UserExtras extras, int? id) {
    final value = _first(extras, 'shown');
    return value.isNotEmpty ? value : identity(extras, id);
  }

  /// The line a filler draws, or null when nobody gives one.
  static Widget? line(PublicIdLine args) {
    for (final entry in Places.entries(publicIdPlace)) {
      final draw = entry.get<Widget? Function(PublicIdLine)>('line');
      final widget = draw?.call(args);
      if (widget != null) return widget;
    }
    return null;
  }
}

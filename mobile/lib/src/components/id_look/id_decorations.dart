import 'package:flutter/widgets.dart';

/// What is handed to whoever decorates an ID: the value, an accent color and effect, and the line style already decided.
class IdDecorationArgs {
  const IdDecorationArgs({
    required this.value,
    required this.color,
    required this.animation,
    required this.animate,
    required this.lineStyle,
    this.plainColor,
    this.surface,
  });

  final String value;

  /// `#RRGGBB` accent color.
  final String color;

  /// An effect name or null; what the decorating feature does with a name (or an unknown one) is its own.
  final Object? animation;

  /// False in list rows and cards: the color stays, the motion does not.
  final bool animate;

  /// Size, height and figures of the line, as the ordinary one is drawn.
  final TextStyle lineStyle;

  final Color? plainColor;

  /// What the value sits on, when it is not the app's card surface.
  final Color? surface;
}

/// The place that decorates how an ID is shown: the ordinary "ID: 123" line is drawn unless the feature that decorates IDs
/// gives this place the line it draws instead.
abstract final class IdDecorations {
  const IdDecorations._();

  static Widget Function(IdDecorationArgs args)? _builder;

  static void provide(Widget Function(IdDecorationArgs args) builder) => _builder = builder;

  static void clear() => _builder = null;

  /// The decorated line, or null when nobody gives one.
  static Widget? build(IdDecorationArgs args) => _builder?.call(args);
}

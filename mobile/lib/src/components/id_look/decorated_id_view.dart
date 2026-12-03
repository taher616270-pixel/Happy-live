import 'package:flutter/widgets.dart';
import 'package:general/src/components/id_look/id_decorations.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart';

/// A public ID line that carries the look of a worn ID: with a [color] the line whoever
/// decorates IDs draws ([IdDecorations]); the ordinary line when that feature is not there.
class DecoratedIdView extends StatelessWidget {
  const DecoratedIdView({
    super.key,
    required this.value,
    this.color,
    this.animation,
    this.extras,
    this.copyable = true,
    this.animate = true,
    this.textStyle,
    this.plainColor,
    this.mainAxisAlignment,
    this.surface,
  });

  final String value;

  /// `#RRGGBB` accent color; null or empty means the ordinary line (or what the user's [extras] give).
  final String? color;

  /// An effect name; read only by whoever decorates IDs.
  final Object? animation;

  final UserExtras? extras;
  final bool copyable;
  final bool animate;
  final TextStyle? textStyle;
  final Color? plainColor;
  final MainAxisAlignment? mainAxisAlignment;
  final Color? surface;

  @override
  Widget build(BuildContext context) {
    final hex = color;
    return PublicIdView(
      value: value,
      extras: extras,
      copyable: copyable,
      animate: animate,
      textStyle: textStyle,
      plainColor: plainColor,
      mainAxisAlignment: mainAxisAlignment,
      surface: surface,
      lineBuilder: hex == null || Methods.safeHexColor(hex) == null
          ? null
          : (lineStyle) => IdDecorations.build(IdDecorationArgs(
                value: value,
                color: hex,
                animation: animation,
                animate: animate,
                lineStyle: lineStyle,
                plainColor: plainColor,
                surface: surface,
              )),
    );
  }
}

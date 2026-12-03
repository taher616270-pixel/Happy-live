import 'package:flutter/widgets.dart';

/// The box a mark of the identity row (a plate, a rank picture) is drawn in: [height] high and `height * aspect` wide, the picture fitted
/// inside (contain), never stretched. [aspect] is the picture's own width/height (the server says it); an animation (SVGA/PAG) gets the same box,
/// its own layer repainted alone so a list of comments does not repaint the animation with the rest of the row.
class IdentityMarkBox extends StatelessWidget {
  const IdentityMarkBox({super.key, required this.height, required this.aspect, required this.child});

  final double height;
  final double aspect;
  final Widget child;

  /// The width this box takes ([height] times the ratio): the row adds these up to fit the marks in one line.
  double get width => height * (aspect.isFinite && aspect > 0 ? aspect : 1.0);

  @override
  Widget build(BuildContext context) {
    final a = aspect.isFinite && aspect > 0 ? aspect : 1.0;
    return RepaintBoundary(
      child: SizedBox(height: height, width: height * a, child: FittedBox(fit: BoxFit.contain, child: child)),
    );
  }
}

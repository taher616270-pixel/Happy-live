import 'package:flutter/material.dart';

/// How wide the tab indicator is: the whole tab, the tab minus 6 dp each side, or a 16 dp dot.
enum AppTabIndicatorSize { full, normal, tiny }

/// The rounded bar under the selected tab; hand it to `TabBar.indicator`.

class AppTabIndicator extends Decoration {
  final double indicatorHeight;
  final Color? indicatorColor;
  final Gradient? indicatorGradient;
  final AppTabIndicatorSize indicatorSize;
  final double? indicatorWidth;
  final double radius;

  /// Shadows painted under the bar (blur and offset as in [BoxShadow]).
  final List<BoxShadow>? shadows;

  const AppTabIndicator({
    required this.indicatorHeight,
    this.indicatorSize = AppTabIndicatorSize.full,
    this.indicatorColor,
    this.indicatorGradient,
    this.radius = 0,
    this.indicatorWidth,
    this.shadows,
  }) : assert(indicatorColor != null || indicatorGradient != null,
            'Either indicatorColor or indicatorGradient must be provided');

  @override
  BoxPainter createBoxPainter([VoidCallback? onChanged]) {
    return _AppTabIndicatorPainter(this, onChanged!);
  }
}

class _AppTabIndicatorPainter extends BoxPainter {
  final AppTabIndicator decoration;

  _AppTabIndicatorPainter(this.decoration, VoidCallback onChanged) : super(onChanged);

  @override
  void paint(Canvas canvas, Offset offset, ImageConfiguration configuration) {
    assert(configuration.size != null);

    Rect? rect;
    double width = decoration.indicatorWidth ?? configuration.size!.width;

    double dx = offset.dx + (configuration.size!.width - width) / 2;

    if (decoration.indicatorSize == AppTabIndicatorSize.full) {
      rect = Offset(
              dx, (configuration.size!.height - decoration.indicatorHeight)) &
          Size(width, decoration.indicatorHeight);
    } else if (decoration.indicatorSize == AppTabIndicatorSize.normal) {
      rect = Offset(dx + 6,
              (configuration.size!.height - decoration.indicatorHeight)) &
          Size(width - 12, decoration.indicatorHeight);
    } else if (decoration.indicatorSize == AppTabIndicatorSize.tiny) {
      rect = Offset(dx + configuration.size!.width / 2 - 8,
              (configuration.size!.height - decoration.indicatorHeight)) &
          Size(16, decoration.indicatorHeight);
    }

    final Paint paint = Paint()..style = PaintingStyle.fill;

    if (decoration.indicatorGradient != null) {
      paint.shader = decoration.indicatorGradient!.createShader(rect!);
    } else {
      paint.color = decoration.indicatorColor!;
    }

    for (final BoxShadow s in decoration.shadows ?? const <BoxShadow>[]) {
      canvas.drawRRect(
          RRect.fromRectAndCorners(
            rect!,
            topRight: Radius.circular(decoration.radius),
            topLeft: Radius.circular(decoration.radius),
            bottomRight: Radius.circular(decoration.radius),
            bottomLeft: Radius.circular(decoration.radius),
          ).shift(s.offset),
          s.toPaint());
    }
    canvas.drawRRect(
        RRect.fromRectAndCorners(
          rect!,
          topRight: Radius.circular(decoration.radius),
          topLeft: Radius.circular(decoration.radius),
          bottomRight: Radius.circular(decoration.radius),
          bottomLeft: Radius.circular(decoration.radius),
        ),
        paint);
  }
}

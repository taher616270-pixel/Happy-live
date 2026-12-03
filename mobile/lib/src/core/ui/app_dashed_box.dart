import 'package:general/src/core/index.dart';

/// A box with a dashed rounded border, for an empty "add a picture" slot. Size
/// it in the caller (`80.w`); the colour defaults to the accent.
class AppDashedBox extends StatelessWidget {
  const AppDashedBox({
    super.key,
    required this.width,
    required this.height,
    this.radius = AppRadius.sm,
    this.color,
    this.strokeWidth = 2,
    this.child,
  });

  final double width;
  final double height;
  final double radius;
  final Color? color;
  final double strokeWidth;
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    return CustomPaint(
      painter: _DashedBorderPainter(
        radius: radius.r,
        color: color ?? AppRole.accentEdge,
        strokeWidth: strokeWidth,
      ),
      child: Container(
        width: width,
        height: height,
        alignment: Alignment.center,
        child: child,
      ),
    );
  }
}

class _DashedBorderPainter extends CustomPainter {
  _DashedBorderPainter({
    required this.radius,
    required this.color,
    required this.strokeWidth,
  });

  final double radius;
  final Color color;
  final double strokeWidth;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = strokeWidth;
    const dashWidth = 6.0;
    const dashSpace = 4.0;
    final path = Path()
      ..addRRect(RRect.fromRectAndRadius(Offset.zero & size, Radius.circular(radius)));
    for (final metric in path.computeMetrics()) {
      double distance = 0;
      while (distance < metric.length) {
        canvas.drawPath(metric.extractPath(distance, distance + dashWidth), paint);
        distance += dashWidth + dashSpace;
      }
    }
  }

  @override
  bool shouldRepaint(_DashedBorderPainter old) =>
      old.radius != radius || old.color != color || old.strokeWidth != strokeWidth;
}

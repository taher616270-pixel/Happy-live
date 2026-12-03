import 'package:general/src/core/index.dart';

/// A progress with a known amount (an upload, a download): [value] is 0 to 1. Use [AppLoading] when the amount is unknown.
/// [AppProgress.circular] can print the percentage in its centre; [AppProgress.linear] is a thin bar in the accent colour.
class AppProgress extends StatelessWidget {
  const AppProgress.circular({
    super.key,
    required this.value,
    this.size = 40,
    this.color,
    this.showPercent = false,
    this.lineWidth = 2.5,
    this.trackColor,
  })  : linear = false,
        height = null,
        backgroundColor = null;

  const AppProgress.linear({super.key, required this.value, this.color, this.height, this.backgroundColor})
      : linear = true,
        size = 0,
        showPercent = false,
        lineWidth = 0,
        trackColor = null;

  final double value;
  final double size;
  final Color? color;
  final bool showPercent;
  final bool linear;

  /// Linear bar thickness in logical pixels (null is [AppSpace.xs]) and its track colour (null is the border).
  final double? height;
  final Color? backgroundColor;

  /// Circular stroke width in logical pixels and its track colour (null is the border).
  final double lineWidth;
  final Color? trackColor;

  @override
  Widget build(BuildContext context) {
    final v = value.isNaN ? 0.0 : value.clamp(0.0, 1.0);
    final ink = color ?? AppRole.accentEdge;
    if (linear) {
      return ClipRRect(
        borderRadius: BorderRadius.circular(AppRadius.full.r),
        child: LinearProgressIndicator(
          value: v,
          minHeight: (height ?? AppSpace.xs).h,
          color: ink,
          backgroundColor: backgroundColor ?? AppRole.border,
        ),
      );
    }
    final side = size.h;
    return SizedBox(
      width: side,
      height: side,
      child: Stack(
        alignment: Alignment.center,
        children: [
          SizedBox.expand(
            child: CircularProgressIndicator(
              value: v,
              strokeWidth: lineWidth,
              color: ink,
              backgroundColor: trackColor ?? AppRole.border,
            ),
          ),
          if (showPercent)
            Text(
              '${(v * 100).round()}%',
              style: context.bodySmall.w600.colorExt(AppRole.textPrimary).size(AppText.minSize),
            ),
        ],
      ),
    );
  }
}

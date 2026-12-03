import 'package:general/src/core/index.dart';

/// A small decorative bar chart (a week of transfers): [values] bars, the last one in the full accent, the rest in the accent at 35% over the card, and
/// an optional [labels] line under them. No touch, no axis. All zeros draw flat grey stubs. A bar's height is its share of the largest value; the values
/// are for the shape only, so a double is fine here (the figures beside it are never drawn from this).
class AppBarChart extends StatelessWidget {
  const AppBarChart({super.key, required this.values, this.labels = const [], this.height = 64});

  final List<num> values;
  final List<String> labels;
  final double height;

  static const double stubHeight = 4;

  @override
  Widget build(BuildContext context) {
    final double top = values.fold<double>(0, (m, v) => v.toDouble() > m ? v.toDouble() : m);
    final bool flat = top <= 0;
    final Color soft = Color.alphaBlend(AppRole.accentEdge.withValues(alpha: 0.35), AppRole.surface);
    final radius = BorderRadius.vertical(top: Radius.circular(6.r));
    return ExcludeSemantics(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          SizedBox(
            height: height,
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                for (var i = 0; i < values.length; i++) ...[
                  if (i > 0) SizedBox(width: AppSpace.xs.w),
                  Expanded(
                    child: Align(
                      alignment: Alignment.bottomCenter,
                      child: Container(
                        key: ValueKey('app_bar_$i'),
                        height: flat ? stubHeight : stubHeight + (height - stubHeight) * (values[i].toDouble() / top).clamp(0.0, 1.0),
                        decoration: BoxDecoration(
                          color: flat ? AppRole.borderStrong : (i == values.length - 1 ? AppRole.accentEdge : soft),
                          borderRadius: radius,
                        ),
                      ),
                    ),
                  ),
                ],
              ],
            ),
          ),
          if (labels.isNotEmpty) ...[
            AppSpace.xs.hBox,
            Row(
              children: [
                for (final l in labels) Expanded(child: Text(l, maxLines: 1, textAlign: TextAlign.center, overflow: TextOverflow.clip, style: AppText.micro(context))),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

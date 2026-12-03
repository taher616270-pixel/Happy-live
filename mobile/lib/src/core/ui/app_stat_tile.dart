import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/app_num_text.dart';

/// A figure with its name (moved, in, out) and, optionally, how it changed. The figure is [value] exactly as the server sent it, on one
/// line, scaled down to fit (9x10^15 and past); [delta] is a ready string ("+12%") coloured by [deltaTone]. Put it in a row of two; the screen turns
/// the row into a column when the figure needs the space.
class AppStatTile extends StatelessWidget {
  const AppStatTile({
    super.key,
    required this.label,
    required this.value,
    this.delta,
    this.deltaTone = AppMiniLabelTone.neutral,
    this.unit,
    this.icon,
    this.onTap,
    this.child,
    this.valueSize = 22,
  });

  final String label;
  final Object? value;
  final String? delta;
  final AppMiniLabelTone deltaTone;
  final Widget? unit;
  final IconData? icon;
  final VoidCallback? onTap;

  /// Under the figure (an [AppBarChart]).
  final Widget? child;
  final double valueSize;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      onTap: onTap,
      padding: EdgeInsets.all(AppSpace.lg.r),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              if (icon != null) ...[Icon(icon, size: AppSize.iconSm.w, color: AppRole.textSecondary), AppSpace.xs.wBox],
              Expanded(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.preview(context))),
              if (delta != null) AppStatusChip(label: delta!, tone: deltaTone),
            ],
          ),
          AppSpace.sm.hBox,
          Row(
            children: [
              if (unit != null) ...[SizedBox(width: (valueSize + 2).w, height: (valueSize + 2).w, child: unit), AppSpace.xs.wBox],
              Expanded(child: AppNumText(value, adaptive: true, style: context.bodyMedium.size(valueSize).w800.colorExt(AppRole.textPrimary))),
            ],
          ),
          if (child != null) ...[AppSpace.md.hBox, child!],
        ],
      ),
    );
  }
}

/// Two [AppStatTile]s side by side that turn into a column when a figure would have to be drawn under [minValueSize] to fit its half (9x10^15 in a half of
/// a 360 screen is about 9sp). Nothing in the kit draws a figure under 12; the pair turns over at 16 by default so that a figure is never a thumbnail.
class AppStatTilePair extends StatelessWidget {
  const AppStatTilePair({super.key, required this.first, required this.second, this.minValueSize = 16});

  final AppStatTile first;
  final AppStatTile second;
  final double minValueSize;

  bool _fits(BuildContext context, AppStatTile t, double half) {
    final painter = TextPainter(
      text: TextSpan(text: AppNum.adaptive(t.value), style: context.bodyMedium.size(minValueSize).w800),
      textDirection: TextDirection.ltr,
      textScaler: MediaQuery.textScalerOf(context),
      maxLines: 1,
    )..layout();
    final double need = painter.width + (t.unit == null ? 0 : (t.valueSize + 2).w + AppSpace.xs.w);
    painter.dispose();
    return need <= half - 2 * AppSpace.lg.r;
  }

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, box) {
        final double gap = AppSpace.md.w;
        final double half = (box.maxWidth - gap) / 2;
        final bool side = _fits(context, first, half) && _fits(context, second, half);
        if (side) {
          return Row(
            key: const ValueKey('app_stat_pair_row'),
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [Expanded(child: first), SizedBox(width: gap), Expanded(child: second)],
          );
        }
        return Column(key: const ValueKey('app_stat_pair_column'), children: [first, SizedBox(height: gap), second]);
      },
    );
  }
}

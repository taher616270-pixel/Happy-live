import 'package:general/src/core/index.dart';

/// The segmented switch of the "me" tab (friends | following | newest): a sunken track, the chosen segment raised on the surface with an edge and a
/// one-pixel shadow. [liveCounts] is how many rooms each list has now (null or 0: no number is drawn).
class MeSwitch extends StatelessWidget {
  const MeSwitch({super.key, required this.controller, required this.labels, required this.liveCounts});

  final TabController controller;
  final List<String> labels;
  final List<int?> liveCounts;

  static const double height = 44;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      child: Container(
        key: const ValueKey('me_switch'),
        height: height.h,
        padding: EdgeInsets.all(AppSpace.xs.r),
        decoration: BoxDecoration(color: AppRole.surfaceSunken, borderRadius: BorderRadius.circular(AppRadius.full)),
        child: AnimatedBuilder(
          animation: controller.animation!,
          builder: (context, _) {
            final selected = controller.animation!.value.round();
            return Row(
              children: [
                for (var i = 0; i < labels.length; i++)
                  Expanded(
                    child: _Segment(
                      key: ValueKey('me_switch_$i'),
                      label: labels[i],
                      count: liveCounts[i],
                      selected: i == selected,
                      onTap: () => controller.animateTo(i),
                    ),
                  ),
              ],
            );
          },
        ),
      ),
    );
  }
}

class _Segment extends StatelessWidget {
  const _Segment({super.key, required this.label, required this.count, required this.selected, required this.onTap});

  final String label;
  final int? count;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final style = selected
        ? context.bodyMedium.size(14).bold.colorExt(AppRole.textPrimary)
        : context.bodyMedium.size(14).w600.colorExt(AppRole.textSecondary);
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Container(
        alignment: Alignment.center,
        decoration: selected
            ? BoxDecoration(
                color: AppRole.surface,
                borderRadius: BorderRadius.circular(AppRadius.full),
                border: Border.all(color: AppRole.border),
                boxShadow: [BoxShadow(color: AppRole.shadow(0.12), blurRadius: 1, offset: const Offset(0, 1))],
              )
            : null,
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Flexible(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: style)),
            if ((count ?? 0) > 0) ...[
              AppSpace.sm.wBox,
              Container(
                width: 20.r,
                height: 20.r,
                alignment: Alignment.center,
                decoration: BoxDecoration(color: AppRole.accentSoft, shape: BoxShape.circle),
                child: Text('$count', style: context.bodySmall.size(11).bold.colorExt(AppRole.accentText)),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

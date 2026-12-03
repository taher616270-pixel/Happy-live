import 'package:general/src/core/index.dart';

/// One choice of [AppSegmented].
class AppSegment<T> {
  const AppSegment({required this.value, required this.label});

  final T value;
  final String label;
}

/// A switch between a few choices that are all in view (today / week / month, the filters of a list): a sunken track, the chosen one filled in the
/// accent. It holds no state and needs no controller: the screen keeps [selected]. Not scrollable; for many or long choices use the pills.
class AppSegmented<T> extends StatelessWidget {
  const AppSegmented({super.key, required this.segments, required this.selected, required this.onChanged}) : assert(segments.length >= 2);

  final List<AppSegment<T>> segments;
  final T selected;
  final ValueChanged<T> onChanged;

  @override
  Widget build(BuildContext context) {
    final Color fill = AppRole.focusRingOnSunken;
    final Color ink = ColorManager.readableInk(AppRole.onAccent, [fill]);
    final Color idle = ColorManager.fadedInk(AppRole.textPrimary, over: [AppRole.surfaceSunken], alpha: 0.75);
    return Container(
      height: 44,
      padding: EdgeInsets.symmetric(horizontal: 2.w),
      decoration: BoxDecoration(color: AppRole.surfaceSunken, borderRadius: BorderRadius.circular(AppRadius.full.r)),
      child: Row(
        children: [
          for (final s in segments)
            Expanded(
              child: Semantics(
                button: true,
                selected: s.value == selected,
                // the whole 44 high column is the tap area; the filled pill is drawn 4 in from its edges
                child: GestureDetector(
                  key: ValueKey('app_segment_${s.value}'),
                  behavior: HitTestBehavior.opaque,
                  onTap: () => onChanged(s.value),
                  child: Padding(
                    padding: EdgeInsets.symmetric(vertical: AppSpace.xs, horizontal: 2.w),
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 160),
                      alignment: Alignment.center,
                      padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
                      decoration: BoxDecoration(
                        color: s.value == selected ? fill : ColorManager.transparent,
                        borderRadius: BorderRadius.circular(AppRadius.full.r),
                      ),
                      child: FittedBox(
                        fit: BoxFit.scaleDown,
                        child: Text(
                          s.label,
                          maxLines: 1,
                          style: context.bodyMedium.size(14).w700.colorExt(s.value == selected ? ink : idle),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

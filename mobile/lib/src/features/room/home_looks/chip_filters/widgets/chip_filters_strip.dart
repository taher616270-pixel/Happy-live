import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/core/index.dart';

/// Zujaji horizontally-scrollable filter chip row driving the parent
/// [TabController] — active chip is a pink filled pill, inactive chips are
/// translucent white. Purely presentational; the controller/index mapping and
/// the tabs it drives are identical to [BarGamesHeaderBar]'s TabBar.
class ChipFiltersStrip extends StatelessWidget {
  final TabController controller;
  final List<String> labels;

  const ChipFiltersStrip({
    super.key,
    required this.controller,
    required this.labels,
  });

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 40.h,
      child: AnimatedBuilder(
        animation: controller,
        builder: (context, _) {
          return ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: EdgeInsetsDirectional.only(start: AppSpace.lg.w, end: AppSpace.lg.w),
            itemCount: labels.length,
            separatorBuilder: (_, __) => AppSpace.sm.wBox,
            itemBuilder: (context, index) {
              final isActive = controller.index == index;
              return GestureDetector(
                onTap: () => controller.animateTo(index),
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 200),
                  padding:
                      EdgeInsets.symmetric(horizontal: HomeLooksSpace.eighteen.w, vertical: AppSpace.sm.h),
                  decoration: BoxDecoration(
                    gradient: isActive
                        ? LinearGradient(
                            colors: HomeLooksColors.ctaRamp(),
                          )
                        : null,
                    // A tint of the page's own ink rather than a fixed
                    // translucent white, which is invisible on a light brand.
                    color: isActive
                        ? null
                        : ColorManager.textPrimary.withValues(alpha: 0.10),
                    borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r),
                  ),
                  alignment: Alignment.center,
                  child: Text(
                    labels[index],
                    style: TextStyle(
                      // Derived, not white: a buyer can pick a light accent,
                      // and white on gold is not text.
                      color: isActive
                          ? ColorManager.inkOn(
                              HomeLooksColors.ctaRamp()
                                  .first)
                          : ColorManager.textPrimary,
                      fontSize: 14.sp,
                      fontWeight: isActive ? FontWeight.w600 : FontWeight.w400,
                    ),
                  ),
                ),
              );
            },
          );
        },
      ),
    );
  }
}
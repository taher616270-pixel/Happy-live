import 'package:general/src/core/index.dart';

/// A small count pill ("3", "99+") for a row or an icon: the danger red (a little deeper where the white ink needs it, as in the danger
/// button) with white ink: 4.5:1 in every look. Draws nothing for zero. The number reads left to right on an Arabic page too ("99+", never
/// "+99"). [ring] is a 2 dp edge of the colour under the pill, which parts it from an icon it overlaps; null draws none.
class AppCountDot extends StatelessWidget {
  const AppCountDot({super.key, required this.count, this.max = 99, this.ring});

  final int count;
  final int max;
  final Color? ring;

  static const double ringWidth = 2;

  @override
  Widget build(BuildContext context) {
    if (count <= 0) return const SizedBox.shrink();
    return Container(
      constraints: BoxConstraints(minWidth: AppSpace.lg.w),
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xs.w),
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: AppRole.dangerFill,
        borderRadius: BorderRadius.circular(AppRadius.full.r),
        border: ring == null ? null : Border.all(color: ring!, width: ringWidth),
      ),
      child: Text(
        count > max ? '$max+' : '$count',
        textDirection: TextDirection.ltr,
        style: context.bodySmall.w600.colorExt(AppRole.onDark).size(AppText.minSize),
      ),
    );
  }
}

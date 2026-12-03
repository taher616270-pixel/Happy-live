import 'package:general/src/core/index.dart';

/// One row of the profile's list card: a 24 icon, the name, a 20 chevron, 56 high.
class ListTileBody extends StatelessWidget {
  const ListTileBody({
    super.key,
    this.icon,
    required this.title,
    required this.onTap,
    this.iconBuilder,
  });
  final String title;
  final IconData? icon;
  final VoidCallback onTap;

  final WidgetBuilder? iconBuilder;

  static const double rowHeight = 56;
  static const double iconSide = 24;
  static const double chevronSide = 20;

  @override
  Widget build(BuildContext context) {
    final Widget? lead = iconBuilder != null
        ? iconBuilder!(context)
        : icon != null
            ? Icon(icon, color: ColorManager.iconColor)
            : null;
    return InkWell(
      onTap: onTap,
      child: SizedBox(
        height: rowHeight.h,
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
          child: Row(
            children: [
              if (lead != null) ...[
                SizedBox(width: iconSide.w, height: iconSide.w, child: FittedBox(fit: BoxFit.contain, child: lead)),
                SizedBox(width: AppSpace.md.w),
              ],
              Expanded(
                child: Text(
                  title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: context.bodyMedium.size(15).w500.colorExt(AppRole.textPrimary),
                ),
              ),
              SizedBox(width: AppSpace.sm.w),
              ForwardChevron(size: chevronSide.w, color: AppRole.textSecondary),
            ],
          ),
        ),
      ),
    );
  }
}

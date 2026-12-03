import 'package:general/src/core/index.dart';

/// How an [AppEntryTile] is framed: a [framed] tile has a border of the tier colour, a [plain] one the quiet border, a [filled] one is the accent fill
/// (the call to action of a row of tiles).
enum AppEntryStyle { framed, plain, filled }

/// A door to another page, in a row of two or three: an [icon], a [title], a one-line [subtitle] under it (what is behind the door: "5 items") and an
/// optional [count] dot. [height] dp tall, the width of its place in the row. It sits on the dark panel a tier page paints, so [framed] and [plain]
/// read in the dark look's inks in both looks; the border of a framed tile is [AppLevelColors.color].
class AppEntryTile extends StatelessWidget {
  const AppEntryTile({
    super.key,
    required this.icon,
    required this.title,
    required this.onTap,
    this.subtitle,
    this.count = 0,
    this.style = AppEntryStyle.plain,
    this.colors,
  });

  final IconData icon;
  final String title;
  final String? subtitle;
  final VoidCallback? onTap;

  /// A red count dot in the corner; 0 draws none.
  final int count;
  final AppEntryStyle style;
  final AppLevelColors? colors;

  static const double height = 78;

  @override
  Widget build(BuildContext context) {
    final bool filled = style == AppEntryStyle.filled;
    final Color fill = filled ? AppRole.accent : AppRole.fixedDarkSurface;
    final Color ink = filled ? AppRole.onAccent : AppRole.fixedDarkText;
    final Color sub = filled ? AppRole.onAccent.withValues(alpha: 0.78) : AppRole.fixedDarkTextSecondary;
    final Color edge = switch (style) {
      AppEntryStyle.framed => (colors ?? AppLevelColors.roles()).color,
      AppEntryStyle.plain => AppRole.fixedDarkBorder,
      AppEntryStyle.filled => AppRole.accent,
    };
    final BorderRadius radius = BorderRadius.circular(AppRadius.lg.r);
    return Semantics(
      button: true,
      label: subtitle == null ? title : '$title, $subtitle',
      excludeSemantics: true,
      child: SizedBox(
        height: height.h,
        child: Stack(
          clipBehavior: Clip.none,
          children: [
            Positioned.fill(
              child: Material(
                color: fill,
                shape: RoundedRectangleBorder(borderRadius: radius, side: BorderSide(color: edge, width: 1.5)),
                clipBehavior: Clip.antiAlias,
                child: InkWell(
                  onTap: onTap,
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: AppSpace.xs.w, vertical: AppSpace.sm.h),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(icon, size: 22.r, color: ink),
                        SizedBox(height: AppSpace.xs.h / 2),
                        FittedBox(fit: BoxFit.scaleDown, child: Text(title, maxLines: 1, textAlign: TextAlign.center, style: context.bodyMedium.size(14).w700.colorExt(ink))),
                        if (subtitle != null) FittedBox(fit: BoxFit.scaleDown, child: Text(subtitle!, maxLines: 1, textAlign: TextAlign.center, style: context.bodySmall.size(12).colorExt(sub))),
                      ],
                    ),
                  ),
                ),
              ),
            ),
            if (count > 0) PositionedDirectional(top: -AppSpace.xs.h, end: AppSpace.sm.w, child: AppCountDot(count: count)),
          ],
        ),
      ),
    );
  }
}

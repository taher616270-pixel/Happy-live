import 'package:general/src/core/index.dart';

/// A quiet round picture for an empty panel (nothing found): a 96 disc in the sunken field colour (the one of the search box, not the raw `field` role, which a light panel can set to white on a white page) with one of the kit's icons at 46 in the
/// secondary ink. Give it to [AppEmptyState.art]. [diameter] sizes it (the icon follows in proportion); [AppQuietDisc.child] puts your own picture in the disc instead of an icon.
class AppQuietDisc extends StatelessWidget {
  const AppQuietDisc(AppSvg this.icon, {super.key, this.compact = false, this.diameter}) : child = null;

  const AppQuietDisc.child(Widget this.child, {super.key, this.diameter})
      : icon = null,
        compact = false;

  final AppSvg? icon;
  final Widget? child;

  /// The small form for a short sheet or tab: a 64 disc with its icon at 30.
  final bool compact;

  /// Width and height in kit units; null: [defaultDiameter] (or [compactDiameter] when [compact]).
  final double? diameter;

  static const double defaultDiameter = 96;
  static const double iconSize = 46;
  static const double compactDiameter = 64;
  static const double compactIconSize = 30;

  @override
  Widget build(BuildContext context) {
    final double d = diameter ?? (compact ? compactDiameter : defaultDiameter);
    final double glyph = diameter != null ? d * iconSize / defaultDiameter : (compact ? compactIconSize : iconSize);
    return Container(
      key: const ValueKey('quiet_disc'),
      width: d.w,
      height: d.w,
      alignment: Alignment.center,
      decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.surfaceSunken, border: Border.all(color: AppRole.border)),
      child: child ?? AppSvgIcon(icon!, size: glyph, color: AppRole.textSecondary),
    );
  }
}

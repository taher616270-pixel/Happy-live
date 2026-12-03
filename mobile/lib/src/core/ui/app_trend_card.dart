import 'package:general/src/core/index.dart';

/// A tall card for a horizontal strip: a picture filling it (the caller builds it) under a dark fade, and a short label with an
/// icon at the bottom (a like count on a trending post). The label is `onDark`, so it reads on any picture. Nothing loads here.
class AppTrendCard extends StatelessWidget {
  const AppTrendCard({super.key, required this.image, required this.label, this.icon = AppSvg.heartFilled, this.onTap});

  /// Fills the card; give it a cover fit.
  final Widget image;
  final String label;
  final AppSvg icon;
  final VoidCallback? onTap;

  /// Size in kit units (scaled with `.w` / `.h` like everything else). The skeleton of a trending strip uses the same.
  static const double width = 112;
  static const double height = 150;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppRadius.md.r);
    return SizedBox(
      key: const ValueKey('trend_card'),
      width: width.w,
      height: height.h,
      child: ClipRRect(
        borderRadius: radius,
        child: Stack(
          fit: StackFit.expand,
          children: [
            ColoredBox(color: AppRole.surfaceSunken, child: image),
            Positioned(
              left: 0,
              right: 0,
              bottom: 0,
              height: 60.h,
              child: DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [ColorManager.transparent, AppRole.shadow(0.7)],
                  ),
                ),
              ),
            ),
            PositionedDirectional(
              start: AppSpace.sm.w + 1.w,
              end: AppSpace.sm.w,
              bottom: AppSpace.sm.h,
              child: Row(
                children: [
                  AppSvgIcon(icon, size: AppSize.iconSm - 4, color: AppRole.onDark),
                  AppSpace.xs.wBox,
                  Flexible(
                    child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.caption(context, color: AppRole.onDark).w700),
                  ),
                ],
              ),
            ),
            Positioned.fill(
              child: Material(
                type: MaterialType.transparency,
                child: InkWell(onTap: onTap),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

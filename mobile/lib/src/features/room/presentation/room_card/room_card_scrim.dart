import 'package:general/src/core/index.dart';

/// The dark that sits under the text on a room card, so the name and the count read on any picture, a pale one included.
///
/// A small strip at the bottom of the card, as tall as its one line (name at one side, count at the other) plus a short lead above it.
/// The lead darkens from nothing to 62%, so the line starts where it is already dark, and the line itself sits on 62% to 85%: white over
/// a white picture holds 4.5 : 1 there. Nothing else of the card is darkened.
class RoomCardScrim extends StatelessWidget {
  const RoomCardScrim({
    super.key,
    required this.child,
    this.padding = EdgeInsetsDirectional.zero,
    this.borderRadius = BorderRadius.zero,
  });

  final Widget child;

  /// Around the content.
  final EdgeInsetsDirectional padding;
  final BorderRadius borderRadius;

  /// What the scrim reaches up above the text, so the text starts where it is already dark.
  static double get lead => AppSpace.md.h;

  static const double leadAlpha = 0.62;
  static const double bottomAlpha = 0.85;

  @override
  Widget build(BuildContext context) => ClipRRect(
        borderRadius: borderRadius,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            SizedBox(
              height: lead,
              width: double.infinity,
              child: DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [ColorManager.black.withValues(alpha: 0.0), ColorManager.black.withValues(alpha: leadAlpha)],
                  ),
                ),
              ),
            ),
            DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [ColorManager.black.withValues(alpha: leadAlpha), ColorManager.black.withValues(alpha: bottomAlpha)],
                ),
              ),
              child: SizedBox(
                width: double.infinity,
                child: Padding(padding: padding, child: child),
              ),
            ),
          ],
        ),
      );
}

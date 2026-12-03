import 'package:general/src/core/index.dart';

/// A circular control button used by the live room's bottom bar and "more"
/// sheet: the kit's icon button for a button over a video (`onCover`), with the kit's count pill.
class LiveControlButton extends StatelessWidget {
  final IconData icon;
  final VoidCallback onTap;

  /// A solid disc of this colour with a white glyph, instead of the dark disc: the "off" state of the mic and the camera (a red glyph on a dark disc read
  /// 1.6:1 over a bright video).
  final Color? filled;

  /// Overrides the glyph color (e.g. danger red for a muted mic).
  final Color? iconColor;
  final double size;

  /// Small count badge (e.g. pending speaker requests). Hidden when `0`.
  final int badgeCount;

  /// When set, the button is rendered with a caption below it (used by the
  /// "more" sheet's labelled actions).
  final String? label;

  const LiveControlButton({
    super.key,
    required this.icon,
    required this.onTap,
    this.iconColor,
    this.filled,
    this.size = 44,
    this.badgeCount = 0,
    this.label,
  });

  @override
  Widget build(BuildContext context) {
    // The kit's disc is black at 45%: under it a second 20% layer makes it 56%, so the button reads over a bright video. The whole 48px box takes the tap
    // (the kit's own ink is 40px). In a slot narrower than 48 only the picture scales down: the tap box keeps the slot's whole width and the 48px height,
    // so no touch falls between two buttons and none is shorter than 44.
    final picture = SizedBox(
      width: 48,
      height: 48,
      child: filled != null
          ? Semantics(
              button: true,
              label: label ?? '',
              excludeSemantics: true,
              onTap: onTap,
              child: Center(
                child: Container(
                  width: 40,
                  height: 40,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(shape: BoxShape.circle, color: filled, border: Border.all(color: AppRole.coverScrimBorder)),
                  child: Icon(icon, size: 24, color: AppRole.onCover),
                ),
              ),
            )
          : Stack(
        alignment: Alignment.center,
        children: [
          Container(width: 40, height: 40, decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.shadow(0.2))),
          AppIconButton(
            icon: icon,
            onPressed: onTap,
            semanticLabel: label ?? '',
            onCover: true,
            count: badgeCount,
            color: iconColor,
          ),
        ],
      ),
    );
    final button = GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: SizedBox.square(dimension: 48, child: FittedBox(fit: BoxFit.scaleDown, child: picture)),
    );

    if (label == null) return button;
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        button,
        AppSpace.sm.hBox,
        Text(label!, style: AppText.caption(context, color: AppRole.onDark)),
      ],
    );
  }
}

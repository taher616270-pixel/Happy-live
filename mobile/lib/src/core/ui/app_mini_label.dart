import 'package:general/src/core/index.dart';

/// Colour family of an [AppMiniLabel]; every one is a palette role, so it follows the theme and a buyer's brand.
enum AppMiniLabelTone { accent, accentSolid, success, warning, danger, info, neutral }

/// A small text mark (an owner, an admin, a new count, a level): a short label on a soft fill of its own colour, or a
/// solid accent. Sized to its content; use it beside a name ([AppConversationHeader.titleMark]) or on a row.
/// The ink reads 4.5:1 on its own 16% wash over every surface a text sits on ([ColorManager.inkOnOwnWash]): a yellow brand colour's accent text was 3.7-4.4:1 on its wash.
class AppMiniLabel extends StatelessWidget {
  const AppMiniLabel({super.key, required this.label, this.tone = AppMiniLabelTone.accent, this.onAccent = false, this.textDirection});

  final String label;
  final AppMiniLabelTone tone;

  /// The label sits on the accent fill (a balance card): its fill is the card's own ink at 16% and the ink is worked out against the accent, whatever [tone].
  final bool onAccent;

  /// A figure or a sign with no Arabic word beside it reads left to right in either direction; null leaves the surrounding direction.
  final TextDirection? textDirection;

  static const double _wash = 0.16;

  /// Fill and ink of a label laid on the accent fill, with the ink made by [ColorManager.inkOnOwnWash] over the accent: the card's own ink
  /// (white or dark, as [AppRole.onAccent] reads) where it reads 4.5:1 on its own wash, else mixed toward whichever of the light and the dark ink the
  /// accent reads best against, and where even that does not give 4.5:1 the wash goes the other way. The fill is opaque (also for a strip that is tapped).
  static (Color, Color) get onAccentColors {
    final Color base = ColorManager.readableInk(AppRole.onAccent, [AppRole.accent]);
    final Color toward = ColorManager.contrastRatio(AppRole.onDark, AppRole.accent) >= ColorManager.contrastRatio(AppRole.coverBlack, AppRole.accent) ? AppRole.onDark : AppRole.coverBlack;
    final Color ink = ColorManager.inkOnOwnWash(base, toward, over: [AppRole.accent], wash: _wash);
    final Color own = Color.alphaBlend(ink.withValues(alpha: _wash), AppRole.accent);
    if (ColorManager.contrastRatio(ink, own) >= 4.5) return (own, ink);
    // a mid-tone accent cannot give 4.5:1 to an ink on that ink's own wash (a white wash lightens the fill under white ink): the wash then goes the other way,
    // darkening the fill under a light ink (the scrim at 18%) and lightening it under a dark one (white at 16%)
    final Color other = Color.alphaBlend(ink.computeLuminance() > 0.5 ? AppRole.shadow(0.18) : ColorMath.white.withValues(alpha: _wash), AppRole.accent);
    return ColorManager.contrastRatio(ink, other) > ColorManager.contrastRatio(ink, own) ? (other, ink) : (own, ink);
  }

  /// Fill and ink of [tone] on the current palette.
  (Color, Color) get colors {
    if (onAccent) return onAccentColors;
    final Color base = switch (tone) {
      AppMiniLabelTone.accent => AppRole.accentText,
      AppMiniLabelTone.accentSolid => AppRole.onAccent,
      AppMiniLabelTone.success => AppRole.successText,
      AppMiniLabelTone.warning => AppRole.warning,
      AppMiniLabelTone.danger => AppRole.dangerText,
      AppMiniLabelTone.info => AppRole.info,
      AppMiniLabelTone.neutral => AppRole.textSecondary,
    };
    final Color ink = tone == AppMiniLabelTone.accentSolid ? base : ColorManager.inkOnOwnWash(base, AppRole.textPrimary, over: AppRole.textSurfaces, wash: _wash);
    final Color fill = tone == AppMiniLabelTone.accentSolid ? AppRole.accent : ink.withValues(alpha: _wash);
    return (fill, ink);
  }

  @override
  Widget build(BuildContext context) {
    final (Color fill, Color ink) = colors;
    return DecoratedBox(
      decoration: BoxDecoration(color: fill, borderRadius: BorderRadius.circular(AppRadius.full)),
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h / 2),
        child: Text(label, textDirection: textDirection, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.micro(context, color: ink).w600),
      ),
    );
  }
}

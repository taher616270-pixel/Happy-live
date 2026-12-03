import 'package:general/src/core/index.dart';

/// Colour role of an [AppIcon].
enum AppIconTone { primary, secondary, accent, onAccent, danger, success }

/// A decorative icon: size from the kit scale and colour from the active palette
/// (dark fixed, light follows the panel colour). Use it instead of a raw `Icon(Icons.x)`.
/// Hidden from screen readers unless [semanticLabel] is given.
class AppIcon extends StatelessWidget {
  const AppIcon(
    this.icon, {
    super.key,
    this.size = AppSize.icon,
    this.tone = AppIconTone.primary,
    this.semanticLabel,
  });

  final IconData icon;

  /// Logical pixels, scaled with `.h`; use [AppSize.icon] or [AppSize.iconSm].
  final double size;
  final AppIconTone tone;
  final String? semanticLabel;

  static Color colorOf(AppIconTone tone) => switch (tone) {
        AppIconTone.primary => AppRole.textPrimary,
        AppIconTone.secondary => AppRole.textSecondary,
        AppIconTone.accent => AppRole.accentText,
        AppIconTone.onAccent => AppRole.onAccent,
        AppIconTone.danger => AppRole.dangerText,
        AppIconTone.success => AppRole.successText,
      };

  @override
  Widget build(BuildContext context) {
    return Icon(
      icon,
      size: size.h,
      color: colorOf(tone),
      semanticLabel: semanticLabel,
    );
  }
}

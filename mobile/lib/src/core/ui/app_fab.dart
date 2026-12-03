import 'package:general/src/core/index.dart';

/// The floating action button of the kit: accent fill, on-accent ink, 56 dp, with a required
/// [semanticLabel]. Give [label] for the extended form (icon + text). Use it instead of a raw
/// `FloatingActionButton`.
class AppFab extends StatelessWidget {
  const AppFab({
    super.key,
    required this.icon,
    required this.onPressed,
    required this.semanticLabel,
    this.label,
  });

  final IconData icon;
  final VoidCallback? onPressed;
  final String semanticLabel;
  final String? label;

  @override
  Widget build(BuildContext context) {
    final Color bg = onPressed == null ? AppRole.surfaceSunken : AppRole.accent;
    final Color fg = onPressed == null ? AppRole.textSecondary : AppRole.onAccent;
    final Widget iconW = Icon(icon, size: AppSize.icon.h, color: fg);
    return Semantics(
      button: true,
      enabled: onPressed != null,
      label: semanticLabel,
      excludeSemantics: true,
      onTap: onPressed,
      child: label == null
          ? FloatingActionButton(
              heroTag: null,
              onPressed: onPressed,
              backgroundColor: bg,
              foregroundColor: fg,
              elevation: 2,
              child: iconW,
            )
          : FloatingActionButton.extended(
              heroTag: null,
              onPressed: onPressed,
              backgroundColor: bg,
              foregroundColor: fg,
              elevation: 2,
              icon: iconW,
              label: Text(label!, style: context.bodyMedium.w600.colorExt(fg)),
            ),
    );
  }
}

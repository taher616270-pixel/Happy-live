import 'dart:ui';

import 'package:flutter/material.dart';

/// TGParty-inspired visual language adapted for Happy Live.
/// These are presentation-only primitives: they never own data or API state.
abstract final class TgPartyPalette {
  static const background = Color(0xFF090711);
  static const backgroundRaised = Color(0xFF100D1B);
  static const surface = Color(0xFF191426);
  static const surfaceElevated = Color(0xFF211A31);
  static const border = Color(0x26FFFFFF);
  static const text = Color(0xFFF8F5FF);
  static const muted = Color(0xFFAAA2BC);
  static const textSecondary = muted;
  static const accent = Color(0xFFE94F9A);
  static const accentPurple = Color(0xFF8B5CF6);
  static const success = Color(0xFF39D6A2);
  static const danger = Color(0xFFFF617A);

  static const accentGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [accent, accentPurple],
  );

  static const pageGradient = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [backgroundRaised, background, Color(0xFF08070D)],
  );
}

/// Consistent rounded card treatment used by adapted TGParty-style pages.
class TgPartyCard extends StatelessWidget {
  const TgPartyCard({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.all(14),
    this.radius = 20,
    this.onTap,
    this.gradient,
  });

  final Widget child;
  final EdgeInsetsGeometry padding;
  final double radius;
  final VoidCallback? onTap;
  final Gradient? gradient;

  @override
  Widget build(BuildContext context) {
    final content = Container(
      padding: padding,
      decoration: BoxDecoration(
        color: gradient == null ? TgPartyPalette.surface : null,
        gradient: gradient,
        borderRadius: BorderRadius.circular(radius),
        border: Border.all(color: TgPartyPalette.border),
        boxShadow: const [
          BoxShadow(
            color: Color(0x30000000),
            blurRadius: 18,
            offset: Offset(0, 7),
          ),
        ],
      ),
      child: child,
    );
    return onTap == null
        ? content
        : Material(
            color: Colors.transparent,
            borderRadius: BorderRadius.circular(radius),
            child: InkWell(
              borderRadius: BorderRadius.circular(radius),
              onTap: onTap,
              child: content,
            ),
          );
  }
}

/// Compact section heading with an optional trailing action.
class TgPartySectionHeader extends StatelessWidget {
  const TgPartySectionHeader({
    super.key,
    required this.title,
    this.subtitle,
    this.action,
    this.onAction,
  });

  final String title;
  final String? subtitle;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(2, 8, 2, 12),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title,
                      style: const TextStyle(
                        color: TgPartyPalette.text,
                        fontSize: 16,
                        fontWeight: FontWeight.w800,
                      )),
                  if (subtitle != null) ...[
                    const SizedBox(height: 3),
                    Text(subtitle!,
                        style: const TextStyle(
                          color: TgPartyPalette.muted,
                          fontSize: 11,
                        )),
                  ],
                ],
              ),
            ),
            if (action != null)
              TextButton(
                onPressed: onAction,
                style: TextButton.styleFrom(
                  foregroundColor: TgPartyPalette.accent,
                  visualDensity: VisualDensity.compact,
                ),
                child: Text(action!),
              ),
          ],
        ),
      );
}

/// Capsule action/tag matching TGParty's pill-shaped controls.
class TgPartyPill extends StatelessWidget {
  const TgPartyPill({
    super.key,
    required this.label,
    this.icon,
    this.selected = false,
    this.onTap,
  });

  final String label;
  final IconData? icon;
  final bool selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Material(
        color: selected
            ? TgPartyPalette.accent.withValues(alpha: .17)
            : TgPartyPalette.surface,
        borderRadius: BorderRadius.circular(30),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(30),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(30),
              border: Border.all(
                color: selected
                    ? TgPartyPalette.accent.withValues(alpha: .65)
                    : TgPartyPalette.border,
              ),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (icon != null) ...[
                  Icon(icon, size: 15,
                      color: selected
                          ? TgPartyPalette.accent
                          : TgPartyPalette.muted),
                  const SizedBox(width: 6),
                ],
                Text(label,
                    style: TextStyle(
                      color: selected
                          ? TgPartyPalette.text
                          : TgPartyPalette.muted,
                      fontSize: 12,
                      fontWeight: selected ? FontWeight.w800 : FontWeight.w600,
                    )),
              ],
            ),
          ),
        ),
      );
}

/// Standard bottom-sheet surface for dialogs and feature sheets.
abstract final class TgPartySheet {
  static BoxDecoration decoration({double radius = 26}) => BoxDecoration(
        color: TgPartyPalette.backgroundRaised,
        borderRadius: BorderRadius.vertical(top: Radius.circular(radius)),
        border: const Border(top: BorderSide(color: TgPartyPalette.border)),
        boxShadow: const [
          BoxShadow(
            color: Color(0x66000000),
            blurRadius: 24,
            offset: Offset(0, -8),
          ),
        ],
      );

  static Future<T?> show<T>({
    required BuildContext context,
    required WidgetBuilder builder,
    bool isScrollControlled = true,
  }) =>
      showModalBottomSheet<T>(
        context: context,
        isScrollControlled: isScrollControlled,
        backgroundColor: Colors.transparent,
        barrierColor: Colors.black.withValues(alpha: .68),
        builder: (context) => ClipRRect(
          borderRadius: const BorderRadius.vertical(top: Radius.circular(26)),
          child: BackdropFilter(
            filter: ImageFilter.blur(sigmaX: 14, sigmaY: 14),
            child: DecoratedBox(
              decoration: decoration(),
              child: builder(context),
            ),
          ),
        ),
      );
}

/// Reusable left/right page transition used by the adapted navigation flows.
class TgPartyPageRoute<T> extends PageRouteBuilder<T> {
  TgPartyPageRoute({required WidgetBuilder builder})
      : super(
          pageBuilder: (context, animation, secondaryAnimation) =>
              builder(context),
          transitionDuration: const Duration(milliseconds: 320),
          reverseTransitionDuration: const Duration(milliseconds: 260),
          transitionsBuilder: (context, animation, secondaryAnimation, child) {
            final curved =
                CurvedAnimation(parent: animation, curve: Curves.easeOutCubic);
            return FadeTransition(
              opacity: curved,
              child: SlideTransition(
                position: Tween<Offset>(
                  begin: const Offset(.08, 0),
                  end: Offset.zero,
                ).animate(curved),
                child: child,
              ),
            );
          },
        );
}

import 'package:general/src/core/index.dart';

/// The two colours a tiered thing (a level, a plan, a rank) brings with it: [color] is the strong one (frames, icons, the title), [light] the pale one
/// (the cream of a button, the filled part of a bar). The panel sends both with the tier; with none given they are the palette accent and the dark look text.
/// Every kit widget that draws a tier takes this and never names a colour of its own.
class AppLevelColors {
  const AppLevelColors({required this.color, required this.light});

  /// The palette accent and the dark look text, for a tier that brings no colours.
  factory AppLevelColors.roles() => AppLevelColors(color: AppRole.accent, light: AppRole.fixedDarkText);

  final Color color;
  final Color light;

  @override
  bool operator ==(Object other) => other is AppLevelColors && other.color == color && other.light == light;

  @override
  int get hashCode => Object.hash(color, light);
}

/// The top of a tier page (a membership centre, a settings page, a store tab): a [emblem] in a halo, the [title], then what the page has to say about it,
/// all optional: a [pill] ("30 days"), a [status] mark ("Your level"), a [caption], a [progress] bar and one [actionLabel] button.
/// It sits on the dark panel the page paints (stars, glow), so every ink is the dark look's ([AppRole.fixedDarkText]) in both looks; the tier's own colours
/// come from [colors]. A [locked] hero shows its emblem faded behind a lock (the page of someone who has not got the tier).
class AppLevelHero extends StatelessWidget {
  const AppLevelHero({
    super.key,
    required this.emblem,
    required this.title,
    this.colors,
    this.pill,
    this.status,
    this.caption,
    this.progress,
    this.locked = false,
    this.actionLabel,
    this.actionIcon,
    this.onAction,
  });

  final Widget emblem;
  final String title;
  final AppLevelColors? colors;

  /// A short chip under the title ("30 days").
  final String? pill;

  /// A small success mark under the title ("Your level - 36 days left").
  final String? status;
  final String? caption;

  /// 0 to 1: how much of the tier is left; null draws no bar.
  final double? progress;
  final bool locked;

  /// The one button under the hero; null (or no [onAction]) draws none.
  final String? actionLabel;
  final IconData? actionIcon;
  final VoidCallback? onAction;

  static const double haloSize = 200;
  static const double emblemSize = 136;

  @override
  Widget build(BuildContext context) {
    final AppLevelColors c = colors ?? AppLevelColors.roles();
    final Color ink = AppRole.fixedDarkText;
    final List<Shadow> glow = [Shadow(color: AppRole.shadow(0.6), blurRadius: 8, offset: const Offset(0, 2))];
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        SizedBox(
          width: haloSize.w,
          height: haloSize.w,
          child: CustomPaint(
            painter: _HaloPainter(ring: c.light, dot: c.color, disc: ink),
            child: Center(
              child: SizedBox(
                width: emblemSize.w,
                height: emblemSize.w,
                child: locked ? _Locked(child: emblem) : emblem,
              ),
            ),
          ),
        ),
        SizedBox(height: AppSpace.xs.h),
        Text(
          title,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          textAlign: TextAlign.center,
          style: context.bodyLarge.size(32).w800.copyWith(color: c.light, shadows: glow, height: 1.15),
        ),
        if (pill != null) ...[
          SizedBox(height: AppSpace.sm.h),
          DecoratedBox(
            decoration: BoxDecoration(color: AppRole.fixedDarkSurface.withValues(alpha: 0.85), borderRadius: BorderRadius.circular(AppRadius.full.r), border: Border.all(color: AppRole.fixedDarkBorder)),
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.xs.h),
              child: Text(pill!, style: context.bodyMedium.size(14).w600.colorExt(ink)),
            ),
          ),
        ],
        if (status != null) ...[
          SizedBox(height: AppSpace.sm.h),
          DecoratedBox(
            decoration: BoxDecoration(color: ColorManager.fillForInk(AppRole.success, AppRole.onDark), borderRadius: BorderRadius.circular(AppRadius.full.r)),
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.xs.h),
              child: Row(mainAxisSize: MainAxisSize.min, children: [
                Icon(Icons.check_rounded, size: 14.r, color: AppRole.onDark),
                SizedBox(width: AppSpace.xs.w),
                Flexible(child: Text(status!, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodySmall.size(12).w600.colorExt(AppRole.onDark))),
              ]),
            ),
          ),
        ],
        if (caption != null) ...[
          SizedBox(height: AppSpace.sm.h),
          Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w),
            child: Text(caption!, textAlign: TextAlign.center, style: context.bodyMedium.size(14).w500.colorExt(ink.withValues(alpha: 0.92)).copyWith(shadows: glow)),
          ),
        ],
        if (progress != null) ...[
          SizedBox(height: AppSpace.sm.h),
          Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.xxxl.w + AppSpace.xs.w),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(AppRadius.full.r),
              child: SizedBox(
                height: 5.h,
                child: LayoutBuilder(
                  builder: (context, box) => Stack(children: [
                    Positioned.fill(child: ColoredBox(color: ink.withValues(alpha: 0.28))),
                    PositionedDirectional(start: 0, top: 0, bottom: 0, width: box.maxWidth * progress!.clamp(0.0, 1.0), child: ColoredBox(color: c.light)),
                  ]),
                ),
              ),
            ),
          ),
        ],
        if (actionLabel != null && onAction != null) ...[
          SizedBox(height: AppSpace.md.h),
          _HeroButton(label: actionLabel!, icon: actionIcon, color: c.light, onPressed: onAction!),
        ],
      ],
    );
  }
}

class _HeroButton extends StatelessWidget {
  const _HeroButton({required this.label, required this.color, required this.onPressed, this.icon});

  final String label;
  final IconData? icon;
  final Color color;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final Color ink = ColorManager.readableInk(AppRole.fixedDarkBg, [color]);
    return Semantics(
      button: true,
      label: label,
      excludeSemantics: true,
      child: Material(
        color: color,
        borderRadius: BorderRadius.circular(AppRadius.md.r),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onPressed,
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: 40.h, minWidth: 132.w),
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w, vertical: AppSpace.sm.h),
              child: Row(mainAxisSize: MainAxisSize.min, mainAxisAlignment: MainAxisAlignment.center, children: [
                if (icon != null) ...[Icon(icon, size: 18.r, color: ink), SizedBox(width: AppSpace.sm.w)],
                Flexible(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(15).w700.colorExt(ink))),
              ]),
            ),
          ),
        ),
      ),
    );
  }
}

class _Locked extends StatelessWidget {
  const _Locked({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    const List<double> grey = [0.33, 0.59, 0.11, 0, 0, 0.33, 0.59, 0.11, 0, 0, 0.33, 0.59, 0.11, 0, 0, 0, 0, 0, 1, 0];
    return Stack(alignment: Alignment.center, children: [
      Opacity(opacity: 0.6, child: ColorFiltered(colorFilter: const ColorFilter.matrix(grey), child: child)),
      Container(
        width: 34.r,
        height: 34.r,
        decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.fixedDarkSurface, border: Border.all(color: AppRole.fixedDarkBorder)),
        child: Icon(Icons.lock_outline_rounded, size: 18.r, color: AppRole.fixedDarkText),
      ),
    ]);
  }
}

/// The halo behind a emblem: a soft disc, a thin ring in the tier's pale colour and four beads of its strong colour on the ring.
class _HaloPainter extends CustomPainter {
  _HaloPainter({required this.ring, required this.dot, required this.disc});

  final Color ring;
  final Color dot;
  final Color disc;

  @override
  void paint(Canvas canvas, Size size) {
    final Offset c = size.center(Offset.zero);
    final double r = size.width / 2;
    canvas.drawCircle(c, r * 0.81, Paint()..color = disc.withValues(alpha: 0.07));
    canvas.drawCircle(c, r * 0.81, Paint()..style = PaintingStyle.stroke..strokeWidth = 1.5..color = ring.withValues(alpha: 0.75));
    canvas.drawCircle(c, r * 0.99, Paint()..style = PaintingStyle.stroke..strokeWidth = 1..color = ring.withValues(alpha: 0.35));
    for (final double a in const [-1.5708, 0, 3.1416, 0.7]) {
      final Offset p = c + Offset.fromDirection(a, r * 0.99);
      canvas.drawCircle(p, 4, Paint()..color = dot);
    }
  }

  @override
  bool shouldRepaint(_HaloPainter old) => old.ring != ring || old.dot != dot || old.disc != disc;
}

import 'dart:ui' as ui;

import 'package:general/src/core/index.dart';

/// A double tap on [child] (a picture) pops a big heart over it, like Instagram, then calls [onDoubleTap] (the caller likes). The heart is
/// `onDark` (white; the role is held to 4.5:1 over the scrim) on a soft glow, so it reads on any picture in every look; it is not the colour of the like button. With the system's animations
/// switched off only [onDoubleTap] runs. Call [AppHeartBurstState.play] through a key to pop it from somewhere else.
class AppHeartBurst extends StatefulWidget {
  const AppHeartBurst({super.key, required this.child, this.onDoubleTap, this.size = 112});

  final Widget child;
  final VoidCallback? onDoubleTap;

  /// Width of the heart, in kit units.
  final double size;

  @override
  State<AppHeartBurst> createState() => AppHeartBurstState();
}

class AppHeartBurstState extends State<AppHeartBurst> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 750));

  /// Plays the burst once; a second call while it plays starts it again.
  void play() {
    if (!mounted || MediaQuery.of(context).disableAnimations) return;
    _c.forward(from: 0);
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onDoubleTap: () {
        play();
        widget.onDoubleTap?.call();
      },
      child: Stack(
        alignment: Alignment.center,
        children: [
          widget.child,
          Positioned.fill(
            child: IgnorePointer(
              child: AnimatedBuilder(
                animation: _c,
                builder: (context, _) {
                  final double t = _c.value;
                  if (!_c.isAnimating) return const SizedBox.shrink();
                  final double pop = Curves.elasticOut.transform((t / 0.5).clamp(0.0, 1.0));
                  final double fade = t < 0.65 ? 1 : (1 - (t - 0.65) / 0.35).clamp(0.0, 1.0);
                  return Opacity(
                    key: const ValueKey('heart_burst'),
                    opacity: fade,
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        gradient: RadialGradient(colors: [AppRole.shadow(0.18), ColorManager.transparent]),
                      ),
                      child: Center(
                        child: Transform.scale(
                          scale: 0.3 + 0.7 * pop,
                          child: Stack(
                            alignment: Alignment.center,
                            children: [
                              AppSvgIcon(AppSvg.heartFilled, size: widget.size * 1.2, color: AppRole.onDark.withValues(alpha: 0.32)),
                              Transform.translate(
                                offset: Offset(0, 4.h),
                                child: ImageFiltered(
                                  imageFilter: ui.ImageFilter.blur(sigmaX: 7.r, sigmaY: 7.r),
                                  child: AppSvgIcon(AppSvg.heartFilled, size: widget.size, color: AppRole.shadow(0.45)),
                                ),
                              ),
                              AppSvgIcon(AppSvg.heartFilled, size: widget.size, color: AppRole.onDark),
                            ],
                          ),
                        ),
                      ),
                    ),
                  );
                },
              ),
            ),
          ),
        ],
      ),
    );
  }
}

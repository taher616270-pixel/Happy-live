import 'package:general/src/core/index.dart';
import 'package:general/src/core/ui/app_svg_icon.dart';
import 'package:visibility_detector/visibility_detector.dart';

/// The small flame before the visitors count of a classic room card: the kit's flame, breathing (it grows and narrows from its foot and leans a
/// little) in a light loop. The loop runs only while the card is on screen and its route is the current one, and stands still when the phone asks
/// for reduced motion. Its ink is the panel's warning role.
class RoomCardFlame extends StatefulWidget {
  const RoomCardFlame({super.key, this.size = 16});

  /// Logical pixels, scaled with `.h`.
  final double size;

  /// One breath of the flame.
  static const Duration period = Duration(milliseconds: 900);

  @override
  State<RoomCardFlame> createState() => _RoomCardFlameState();
}

class _RoomCardFlameState extends State<RoomCardFlame> with SingleTickerProviderStateMixin {
  late final AnimationController _loop = AnimationController(vsync: this, duration: RoomCardFlame.period);
  final Key _visibility = UniqueKey();
  bool _onScreen = false;
  bool _reduceMotion = false;

  /// False while the page the flame is on is not the one on top (a room opened over the home): Flutter turns the tickers of the page below off.
  bool _pageActive = true;

  static const double _grow = 0.10;
  static const double _lean = 0.05;

  void _sync() {
    final run = _onScreen && !_reduceMotion && _pageActive;
    if (run && !_loop.isAnimating) {
      _loop.repeat(reverse: true);
    } else if (!run && _loop.isAnimating) {
      _loop.stop();
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _reduceMotion = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    _pageActive = TickerMode.of(context);
    _sync();
  }

  @override
  void dispose() {
    _loop.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final flame = AppSvgIcon(AppSvg.flame, size: widget.size, color: AppRole.warning);
    return VisibilityDetector(
      key: _visibility,
      onVisibilityChanged: (info) {
        final seen = info.visibleFraction > 0;
        if (seen == _onScreen || !mounted) return;
        _onScreen = seen;
        _sync();
      },
      child: AnimatedBuilder(
        animation: _loop,
        child: flame,
        builder: (context, child) {
          final t = Curves.easeInOut.transform(_loop.value);
          return Transform(
            alignment: Alignment.bottomCenter,
            transform: Matrix4.identity()
              ..rotateZ((t - 0.5) * 2 * _lean)
              ..scale(1.0 - (t - 0.5) * _grow, 1.0 + (t - 0.5) * 2 * _grow),
            child: child,
          );
        },
      ),
    );
  }
}

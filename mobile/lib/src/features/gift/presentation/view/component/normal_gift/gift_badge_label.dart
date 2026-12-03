import 'package:intl/intl.dart' as intl;
import 'package:general/src/core/index.dart';

// Not `text_scroll` (the live header's): it runs a 50 ms periodic timer and a ScrollController for EVERY instance, short text included, and it
// has no reduced-motion mode; a gifts box holds dozens of badges. The pace (hold, speed) is the shared [AppMarquee].
const Duration giftBadgeMarqueeMinWalk = Duration(milliseconds: 500);

/// The direction a label is read in: its own when it starts with an RTL letter (an Arabic event name in an English app), else the screen's.
TextDirection giftBadgeLabelDirection(BuildContext context, String text) =>
    intl.Bidi.startsWithRtl(text) ? TextDirection.rtl : Directionality.of(context);

/// The text of an event badge, never cut. When it fits the span it is a plain [Text]. When it is longer than the span it walks: it moves to
/// show its end, waits a second, walks back and waits again, in the direction the text is read. With reduced motion it does not move, it
/// shrinks until it fits, never under the kit's smallest text ([AppText.minSize]); a name too long even then ends with an ellipsis. Only a label that is longer than its span owns a controller, so the many short badges of the gifts box cost nothing,
/// and the controller repaints the label alone, never the sheet.
class GiftBadgeLabel extends StatelessWidget {
  const GiftBadgeLabel({required this.text, required this.style, super.key});

  final String text;
  final TextStyle style;

  @override
  Widget build(BuildContext context) {
    final direction = giftBadgeLabelDirection(context, text);
    final scaler = MediaQuery.textScalerOf(context);

    return LayoutBuilder(
      builder: (context, constraints) {
        final span = constraints.maxWidth;
        final painter = TextPainter(
          text: TextSpan(text: text, style: style),
          textDirection: direction,
          textScaler: scaler,
          maxLines: 1,
        )..layout();
        final width = painter.width;
        final height = painter.height;
        painter.dispose();

        final plain = Text(text, maxLines: 1, softWrap: false, textDirection: direction, style: style);
        if (!span.isFinite || width <= span + 0.5) return plain;

        if (MediaQuery.disableAnimationsOf(context)) {
          final natural = style.fontSize;
          final minScale = natural == null || natural <= 0 ? 1.0 : (AppText.minSize.sp / natural).clamp(0.0, 1.0);
          if (span / width >= minScale && minScale < 1) {
            return FittedBox(fit: BoxFit.scaleDown, alignment: AlignmentDirectional.centerStart, child: plain);
          }
          final floor = natural == null ? style : style.copyWith(fontSize: natural * minScale);

          return Text(text, maxLines: 1, softWrap: false, overflow: TextOverflow.ellipsis, textDirection: direction, style: floor);
        }

        return _GiftBadgeMarquee(
          key: const ValueKey('gift_badge_marquee'),
          text: text,
          style: style,
          direction: direction,
          span: span,
          distance: width - span,
          height: height,
        );
      },
    );
  }
}

class _GiftBadgeMarquee extends StatefulWidget {
  const _GiftBadgeMarquee({
    required this.text,
    required this.style,
    required this.direction,
    required this.span,
    required this.distance,
    required this.height,
    super.key,
  });

  final String text;
  final TextStyle style;
  final TextDirection direction;
  final double span;
  final double distance;
  final double height;

  @override
  State<_GiftBadgeMarquee> createState() => _GiftBadgeMarqueeState();
}

class _GiftBadgeMarqueeState extends State<_GiftBadgeMarquee> with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(vsync: this);
  late Animation<double> _walk;

  @override
  void initState() {
    super.initState();
    _prepare();
  }

  @override
  void didUpdateWidget(covariant _GiftBadgeMarquee old) {
    super.didUpdateWidget(old);
    if (old.distance != widget.distance) _prepare();
  }

  void _prepare() {
    final walkMs = (widget.distance / AppMarquee.speed * 1000).round().clamp(giftBadgeMarqueeMinWalk.inMilliseconds, 1 << 30);
    final holdMs = AppMarquee.hold.inMilliseconds;
    _controller.duration = Duration(milliseconds: 2 * (holdMs + walkMs));
    _walk = TweenSequence<double>([
      TweenSequenceItem(tween: ConstantTween(0), weight: holdMs.toDouble()),
      TweenSequenceItem(tween: Tween(begin: 0.0, end: 1.0).chain(CurveTween(curve: Curves.easeInOut)), weight: walkMs.toDouble()),
      TweenSequenceItem(tween: ConstantTween(1), weight: holdMs.toDouble()),
      TweenSequenceItem(tween: Tween(begin: 1.0, end: 0.0).chain(CurveTween(curve: Curves.easeInOut)), weight: walkMs.toDouble()),
    ]).animate(_controller);
    _controller
      ..reset()
      ..repeat();
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // The text starts at the reading edge; to show its end it moves against the reading direction.
    final sign = widget.direction == TextDirection.rtl ? 1.0 : -1.0;

    return RepaintBoundary(
      child: ClipRect(
        child: SizedBox(
          width: widget.span,
          height: widget.height,
          child: OverflowBox(
            minWidth: 0,
            maxWidth: double.infinity,
            alignment: widget.direction == TextDirection.rtl ? Alignment.centerRight : Alignment.centerLeft,
            child: AnimatedBuilder(
              animation: _walk,
              child: Text(widget.text, maxLines: 1, softWrap: false, textDirection: widget.direction, style: widget.style),
              builder: (context, child) => Transform.translate(offset: Offset(sign * widget.distance * _walk.value, 0), child: child),
            ),
          ),
        ),
      ),
    );
  }
}

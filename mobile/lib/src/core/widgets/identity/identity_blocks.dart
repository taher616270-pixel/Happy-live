import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/ui/color_manager.dart';
import 'package:general/src/core/widgets/identity/identity_chip.dart';
import 'package:general/src/core/widgets/identity/identity_loaded.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';

/// The parts under the identity row: no heading, every item in a 32x32 box, 6 apart, scrolling sideways with a fade on the end side
/// when there are more than fit. Nothing is drawn (no empty 32) when no feature gives an item. A feature fills [identityStrip].
class IdentityStrip extends StatefulWidget {
  const IdentityStrip({super.key, required this.subject, this.centered = false, this.onTap, this.topGap = 0, this.listens = true, this.itemSize});

  final IdentitySubject subject;

  /// A row shorter than the width sits in the middle (the small sheet) instead of at the start (the big header).
  final bool centered;
  final VoidCallback? onTap;

  /// Space above the strip, there only when it draws something.
  final double topGap;

  /// False when a parent (the IdentityBlock) already listens to the directory and hands the loaded subject: one listener, not two.
  final bool listens;

  /// One item's side in dp before ScreenUtil; null is the standard [IdentityTokens.stripItem].
  final double? itemSize;

  @override
  State<IdentityStrip> createState() => _IdentityStripState();
}

class _IdentityStripState extends State<IdentityStrip> {
  final ScrollController _scroll = ScrollController();

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  List<Widget> _parts(BuildContext context, IdentitySubject subject) {
    final out = <Widget>[];
    for (final entry in identityStrip.visible()) {
      try {
        out.addAll(entry.builder(context, subject) ?? const <Widget>[]);
      } catch (error, stack) {
        FlutterError.reportError(FlutterErrorDetails(
          exception: error,
          stack: stack,
          library: 'identity strip',
          context: ErrorDescription('while building the "${entry.id}" parts'),
        ));
      }
    }
    return out;
  }

  @override
  Widget build(BuildContext context) => identityLoaded(subject: widget.subject, listens: widget.listens, builder: (s) => _drawFor(context, s));

  Widget _drawFor(BuildContext context, IdentitySubject subject) {
    final parts = _parts(context, subject);
    if (parts.isEmpty) return const SizedBox.shrink();
    final size = (widget.itemSize ?? IdentityTokens.stripItem).w;
    final gap = IdentityTokens.stripGap.w;
    final list = ListView.separated(
      controller: _scroll,
      scrollDirection: Axis.horizontal,
      shrinkWrap: true,
      physics: const ClampingScrollPhysics(),
      itemCount: parts.length,
      separatorBuilder: (_, __) => SizedBox(width: gap),
      itemBuilder: (_, i) => SizedBox(width: size, height: size, child: FittedBox(fit: BoxFit.contain, child: SizedBox(width: size, height: size, child: parts[i]))),
    );
    final row = LayoutBuilder(builder: (context, c) {
      final content = parts.length * size + (parts.length - 1) * gap;
      final overflows = c.hasBoundedWidth && content > c.maxWidth;
      return AnimatedBuilder(
        animation: _scroll,
        builder: (context, _) {
          if (!overflows) return list;
          final atEnd = _scroll.hasClients && _scroll.position.extentAfter <= 0.5;
          final fade = IdentityTokens.stripFade.w;
          // The mask stays in the tree at the end of the scroll (fully opaque there): taking it out would rebuild the list and lose its place.
          return ShaderMask(
            blendMode: BlendMode.dstIn,
            shaderCallback: (bounds) => LinearGradient(
              begin: AlignmentDirectional.centerStart,
              end: AlignmentDirectional.centerEnd,
              colors: [ColorMath.black, ColorMath.black, atEnd ? ColorMath.black : Colors.transparent],
              stops: [0, 1 - fade / bounds.width, 1],
            ).createShader(bounds, textDirection: Directionality.of(context)),
            child: list,
          );
        },
      );
    });
    final boxed = SizedBox(
      height: size,
      child: Align(alignment: widget.centered ? Alignment.center : AlignmentDirectional.centerStart, child: row),
    );
    final tappable = widget.onTap == null ? boxed : GestureDetector(behavior: HitTestBehavior.opaque, onTap: widget.onTap, child: boxed);
    return widget.topGap == 0 ? tappable : Padding(padding: EdgeInsets.only(top: widget.topGap), child: tappable);
  }
}

/// The cards under the identity row (each feature's card). Draws every card that gives a widget, in order, and nothing (no heading, no empty box) when none does. Each card owns its own spacing and its own hiding.
class IdentityCard extends StatelessWidget {
  const IdentityCard({super.key, required this.subject, required this.size});

  final IdentitySubject subject;
  final IdentityCardSize size;

  @override
  Widget build(BuildContext context) {
    final cards = <Widget>[];
    for (final entry in identityCards.visible()) {
      try {
        final built = entry.builder(context, subject, size);
        if (built != null) cards.add(built);
      } catch (error, stack) {
        FlutterError.reportError(FlutterErrorDetails(
          exception: error,
          stack: stack,
          library: 'identity card',
          context: ErrorDescription('while building the "${entry.id}" identity card'),
        ));
      }
    }
    if (cards.isEmpty) return const SizedBox.shrink();
    if (cards.length == 1) return cards.first;
    return Column(mainAxisSize: MainAxisSize.min, children: cards);
  }
}

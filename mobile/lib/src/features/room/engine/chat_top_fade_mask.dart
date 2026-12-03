import 'package:flutter/material.dart';
import 'package:general/src/core/index.dart';

/// How tall the fade at the top edge of the chat list is: about two messages.
const double kChatTopFadeHeight = 90;

/// How faded the top edge is for a given scroll offset: 0 while nothing is
/// above the edge, 1 once a full [fadeHeight] of content is.
double chatTopFadeStrength(double offset, double fadeHeight) =>
    (offset / fadeHeight).clamp(0.0, 1.0);

/// The mask gradient: the top edge is `1 - strength` opaque and rises to fully
/// opaque at [end] (a 0..1 fraction of the list height).
LinearGradient chatTopFadeGradient(double strength, double end) =>
    LinearGradient(
      begin: Alignment.topCenter,
      end: Alignment.bottomCenter,
      colors: [
        ColorManager.white.withValues(alpha: 1 - strength),
        ColorManager.white,
      ],
      stops: [0, end],
    );

/// Fades whatever is scrolled up against the top edge of the chat list, so the
/// oldest visible message melts away instead of being cut off.
///
/// The fade only grows with the scroll offset: while the whole chat still fits
/// (nothing is above the edge) the first message stays fully readable, and the
/// fade reaches full strength once a fade-height of content is above the edge.
class ChatTopFadeMask extends StatelessWidget {
  const ChatTopFadeMask({
    required this.controller,
    required this.child,
    this.fadeHeight = kChatTopFadeHeight,
    super.key,
  });

  final ScrollController controller;
  final double fadeHeight;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        return AnimatedBuilder(
          animation: controller,
          child: child,
          builder: (context, child) {
            final offset = controller.hasClients &&
                    controller.positions.length == 1 &&
                    controller.position.hasPixels
                ? controller.offset
                : 0.0;
            final strength = chatTopFadeStrength(offset, fadeHeight);
            final end = constraints.maxHeight.isFinite &&
                    constraints.maxHeight > 0
                ? (fadeHeight / constraints.maxHeight).clamp(0.0, 1.0)
                : 0.0;
            return ShaderMask(
              blendMode: BlendMode.dstIn,
              shaderCallback: (rect) =>
                  chatTopFadeGradient(strength, end).createShader(rect),
              child: child,
            );
          },
        );
      },
    );
  }
}

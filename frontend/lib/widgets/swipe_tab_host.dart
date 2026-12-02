import 'package:flutter/material.dart';

/// Adds TGParty-style horizontal tab switching without replacing Happy Live's
/// existing tab widgets, navigation callbacks, or IndexedStack state retention.
class SwipeTabHost extends StatelessWidget {
  const SwipeTabHost({
    super.key,
    required this.index,
    required this.itemCount,
    required this.onIndexChanged,
    required this.child,
  });

  final int index;
  final int itemCount;
  final ValueChanged<int> onIndexChanged;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.translucent,
      onHorizontalDragEnd: (details) {
        final velocity = details.primaryVelocity ?? 0;
        if (velocity.abs() < 180) return;

        // A left swipe advances to the next tab; a right swipe goes back.
        final next = velocity < 0 ? index + 1 : index - 1;
        if (next >= 0 && next < itemCount && next != index) {
          onIndexChanged(next);
        }
      },
      child: child,
    );
  }
}

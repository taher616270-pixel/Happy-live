import 'package:flutter/material.dart';

class MultiTapCard extends StatefulWidget {
  final Widget child;
  final VoidCallback onTap;

  /// Called for every touch that reaches the card; `swallowed` is true when the 2.5s throttle ate it.
  final void Function(bool swallowed)? onTapSeen;

  const MultiTapCard({
    super.key,
    required this.child,
    required this.onTap,
    this.onTapSeen,
  });

  @override
  // ignore: library_private_types_in_public_api
  _MultiTapCardState createState() => _MultiTapCardState();
}

class _MultiTapCardState extends State<MultiTapCard> {
  DateTime? lastTapTime;
  void _handleTap() {
    final now = DateTime.now();

    if (lastTapTime != null) {
      if ((now.difference(lastTapTime!).inMilliseconds < 2500)) {
        widget.onTapSeen?.call(true);
        return;
      }
    }
    lastTapTime = now;
    widget.onTapSeen?.call(false);
    widget.onTap();
  }

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: _handleTap,
      child: widget.child,
    );
  }
}

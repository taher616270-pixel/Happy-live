import 'package:flutter/material.dart';

/// The search field of the chats list, hidden when the page opens, like WhatsApp: it shows when the person pulls the list down
/// at its top or scrolls it back toward the top, and goes away again when the list is scrolled down, unless it is in use ([keepOpen]).
/// It only listens: the notifications keep going up, so a pull-to-refresh above or below keeps working.
class SearchReveal extends StatefulWidget {
  const SearchReveal({super.key, required this.search, required this.child, this.keepOpen = false});

  final Widget search;
  final Widget child;

  /// True while the field has text or focus: it stays on screen.
  final bool keepOpen;

  @override
  State<SearchReveal> createState() => _SearchRevealState();
}

class _SearchRevealState extends State<SearchReveal> {
  bool _shown = false;

  bool get shown => _shown || widget.keepOpen;

  bool _onScroll(ScrollNotification n) {
    if (n.metrics.axis != Axis.vertical) return false;
    final byFinger = (n is ScrollUpdateNotification && n.dragDetails != null) ||
        (n is OverscrollNotification && n.dragDetails != null);
    if (!byFinger) return false;
    if (n is OverscrollNotification && n.overscroll < 0) {
      _set(true);
    } else if (n is ScrollUpdateNotification) {
      final delta = n.scrollDelta ?? 0;
      if (delta < 0) _set(true);
      if (delta > 0 && n.metrics.pixels > 24) _set(false);
    }
    return false;
  }

  void _set(bool value) {
    if (_shown == value) return;
    setState(() => _shown = value);
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        AnimatedSize(
          duration: const Duration(milliseconds: 180),
          alignment: Alignment.topCenter,
          child: shown ? widget.search : const SizedBox(width: double.infinity),
        ),
        Expanded(child: NotificationListener<ScrollNotification>(onNotification: _onScroll, child: widget.child)),
      ],
    );
  }
}

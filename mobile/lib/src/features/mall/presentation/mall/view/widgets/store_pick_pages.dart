import 'package:flutter/material.dart';

/// The body of a store tab that is split into picks (categories): one page per pick, swiped sideways. The direction follows the text direction
/// (a PageView reads it), so in Arabic the next pick is to the left. The pages do not bounce: at the edge the store hands the swipe to the
/// next kind (see MallPage).
class StorePickPages extends StatefulWidget {
  const StorePickPages({
    super.key,
    required this.ids,
    required this.selected,
    required this.onSelect,
    required this.page,
  });

  final List<int> ids;
  final int? selected;
  final ValueChanged<int> onSelect;
  final Widget Function(int id) page;

  @override
  State<StorePickPages> createState() => _StorePickPagesState();
}

class _StorePickPagesState extends State<StorePickPages> {
  late final PageController _controller = PageController(initialPage: _indexOf(widget.selected));

  /// True while the pages move because [StorePickPages.selected] changed (not because a finger did): the pages passed on the way are not picks.
  bool _moving = false;

  int _indexOf(int? id) {
    final i = widget.ids.indexOf(id ?? -1);
    return i < 0 ? 0 : i;
  }

  @override
  void didUpdateWidget(StorePickPages old) {
    super.didUpdateWidget(old);
    final target = _indexOf(widget.selected);
    if (!_controller.hasClients || _controller.page?.round() == target) return;
    _follow(target);
  }

  Future<void> _follow(int target) async {
    final from = _controller.page?.round() ?? target;
    if ((from - target).abs() > 1) {
      _controller.jumpToPage(target);
      return;
    }
    _moving = true;
    try {
      await _controller.animateToPage(target, duration: const Duration(milliseconds: 250), curve: Curves.easeOut);
    } finally {
      _moving = false;
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return PageView.builder(
      controller: _controller,
      // Clamping, not bouncing: running into the edge is what moves to the next kind.
      physics: const ClampingScrollPhysics(),
      itemCount: widget.ids.length,
      onPageChanged: (i) {
        if (_moving) return;
        widget.onSelect(widget.ids[i]);
      },
      itemBuilder: (context, i) => KeyedSubtree(
        key: ValueKey('store_pick_page_${widget.ids[i]}'),
        child: widget.page(widget.ids[i]),
      ),
    );
  }
}

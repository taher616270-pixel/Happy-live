import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chat_strings.dart';

/// Keeps a reversed conversation list where the reader left it: new messages arriving while the reader is up in the history do not move the screen (a count shows on the arrow instead), a message sent by the reader brings the list to the bottom, and at the bottom new messages just come in.
class ConversationScrollKeeper extends StatefulWidget {
  const ConversationScrollKeeper({
    super.key,
    required this.controller,
    required this.keys,
    required this.newestIsMine,
    required this.child,
    this.indexStep = 1,
  });

  final ScrollController controller;

  /// The identity of each message, newest first. It must not change when a message goes from sending to sent.
  final List<Object?> keys;
  final bool newestIsMine;

  /// How many list slots one message takes: 2 for a list with separators.
  final int indexStep;
  final Widget child;

  static const double awayThreshold = 120;

  @override
  State<ConversationScrollKeeper> createState() => _ConversationScrollKeeperState();
}

class _Anchor {
  const _Anchor(this.index, this.offset, this.maxExtent);
  final int index;
  final double offset;
  final double maxExtent;
}

class _ConversationScrollKeeperState extends State<ConversationScrollKeeper> {
  int _unseen = 0;
  bool _away = false;

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_onScroll);
  }

  @override
  void didUpdateWidget(ConversationScrollKeeper old) {
    super.didUpdateWidget(old);
    if (old.controller != widget.controller) {
      old.controller.removeListener(_onScroll);
      widget.controller.addListener(_onScroll);
    }
    final before = old.keys;
    final after = widget.keys;
    if (before.isEmpty || after.isEmpty) return;
    final arrived = after.indexOf(before.first);
    if (arrived <= 0) return;
    final c = widget.controller;
    if (!c.hasClients) return;
    if (widget.newestIsMine) {
      _unseen = 0;
      WidgetsBinding.instance.addPostFrameCallback((_) => _toBottom());
      return;
    }
    if (c.position.pixels <= ConversationScrollKeeper.awayThreshold) return;
    _unseen += arrived;
    final anchor = _capture(c.position.pixels, c.position.maxScrollExtent);
    WidgetsBinding.instance.addPostFrameCallback((_) => _restore(anchor, arrived * widget.indexStep));
  }

  @override
  void dispose() {
    widget.controller.removeListener(_onScroll);
    super.dispose();
  }

  void _onScroll() {
    final c = widget.controller;
    if (!c.hasClients) return;
    final away = c.position.pixels > ConversationScrollKeeper.awayThreshold;
    if (away == _away && (away || _unseen == 0)) return;
    setState(() {
      _away = away;
      if (!away) _unseen = 0;
    });
  }

  void _toBottom() {
    final c = widget.controller;
    if (!mounted || !c.hasClients) return;
    if (c.position.pixels != 0) c.jumpTo(0);
  }

  RenderSliverMultiBoxAdaptor? _sliver() {
    RenderSliverMultiBoxAdaptor? found;
    void visit(RenderObject o) {
      if (found != null) return;
      if (o is RenderSliverMultiBoxAdaptor) {
        found = o;
        return;
      }
      o.visitChildren(visit);
    }

    context.findRenderObject()?.visitChildren(visit);
    return found;
  }

  _Anchor? _capture(double pixels, double maxExtent) {
    final sliver = _sliver();
    if (sliver == null) return null;
    RenderBox? child = sliver.firstChild;
    while (child != null) {
      final data = child.parentData! as SliverMultiBoxAdaptorParentData;
      final offset = data.layoutOffset ?? 0;
      if (data.index != null && offset + child.size.height > pixels) return _Anchor(data.index!, offset, maxExtent);
      child = sliver.childAfter(child);
    }
    return null;
  }

  void _restore(_Anchor? anchor, int shift) {
    final c = widget.controller;
    if (anchor == null || !mounted || !c.hasClients) return;
    final sliver = _sliver();
    double? delta;
    if (sliver != null) {
      RenderBox? child = sliver.firstChild;
      while (child != null) {
        final data = child.parentData! as SliverMultiBoxAdaptorParentData;
        if (data.index == anchor.index + shift) {
          delta = (data.layoutOffset ?? 0) - anchor.offset;
          break;
        }
        child = sliver.childAfter(child);
      }
    }
    delta ??= c.position.maxScrollExtent - anchor.maxExtent;
    if (delta == 0) return;
    c.jumpTo((c.position.pixels + delta).clamp(c.position.minScrollExtent, double.infinity));
  }

  @override
  Widget build(BuildContext context) {
    return Stack(
      children: [
        Positioned.fill(child: widget.child),
        if (_away)
          PositionedDirectional(
            end: AppSpace.md.w,
            bottom: AppSpace.md.h,
            child: Stack(
              clipBehavior: Clip.none,
              children: [
                AppFab(
                  key: const ValueKey('conversation_scroll_to_latest'),
                  icon: Icons.keyboard_arrow_down,
                  semanticLabel: ChatStrings.scrollToLatest.tr(),
                  onPressed: _toBottom,
                ),
                if (_unseen > 0)
                  PositionedDirectional(
                    top: -AppSpace.xs.h,
                    end: -AppSpace.xs.w,
                    child: AppCountDot(key: const ValueKey('conversation_unseen_count'), count: _unseen),
                  ),
              ],
            ),
          ),
      ],
    );
  }
}

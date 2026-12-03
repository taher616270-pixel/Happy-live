import 'package:flutter/scheduler.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/features/live/presentation/widgets/live_intro_bubble.dart';

/// The rank chip row of the header: the intro sits over it, so the overlay measures it.
final GlobalKey liveRankChipKey = GlobalKey(debugLabel: 'live_rank_chip');

/// The broadcast's intro as a layer of the screen's foreground, never a child of the header's Column: in the flow it pushed the rank chip down
/// 43 px for its ten seconds and gave the chat's room back after. It is drawn right over the chip, over the header, takes no height and no touch.
class LiveIntroOverlay extends StatefulWidget {
  const LiveIntroOverlay({super.key, this.anchorKey, this.listenable, this.intro, this.visibleFor = kLiveIntroBubbleFor});

  /// The widget the intro hangs under (the header's rank chip row).
  final GlobalKey? anchorKey;

  /// Fires when the stream lands or changes (the session's `roomChanges`).
  final Listenable? listenable;

  /// The text to show; the session's current stream intro when none is given.
  final String Function()? intro;

  final Duration visibleFor;

  @override
  State<LiveIntroOverlay> createState() => _LiveIntroOverlayState();
}

class _LiveIntroOverlayState extends State<LiveIntroOverlay> {
  double? _bottom;

  GlobalKey get _anchor => widget.anchorKey ?? liveRankChipKey;

  Listenable get _listenable => widget.listenable ?? LiveEngineSession.instance.roomChanges;

  String _text() => widget.intro != null ? widget.intro!() : (LiveEngineSession.instance.roomOrNull?.intro ?? '');

  String _streamKey() => '${LiveEngineSession.instance.roomOrNull?.streamId}';

  /// How far the anchor's top is from the overlay's bottom edge: the bubble sits that far up, right over the anchor.
  void _measure() {
    if (!mounted) return;
    final anchor = _anchor.currentContext?.findRenderObject();
    final me = context.findRenderObject();
    if (anchor is! RenderBox || me is! RenderBox || !anchor.attached || !anchor.hasSize || !me.attached) return;
    final anchorTop = me.globalToLocal(anchor.localToGlobal(Offset.zero)).dy;
    final fromBottom = me.size.height - anchorTop;
    if (_bottom == null || (_bottom! - fromBottom).abs() > 0.5) setState(() => _bottom = fromBottom);
  }

  @override
  Widget build(BuildContext context) {
    SchedulerBinding.instance.addPostFrameCallback((_) => _measure());
    // always the whole layer, so the measure below knows where its bottom edge is
    return SizedBox.expand(child: ListenableBuilder(
      listenable: _listenable,
      builder: (context, _) {
        final text = _text();
        // the clock of the bubble starts when there is a place and a text
        if (_bottom == null || text.trim().isEmpty) return const SizedBox.shrink();
        return IgnorePointer(
          child: Stack(
            children: [
              Positioned(
                bottom: _bottom,
                left: 0,
                right: 0,
                child: Padding(
                  padding: EdgeInsetsDirectional.only(start: AppSpace.sm.w, bottom: AppSpace.xs.h),
                  child: Align(
                    alignment: AlignmentDirectional.bottomStart,
                    child: LiveIntroBubble(key: ValueKey('live_intro_${_streamKey()}'), text: text, visibleFor: widget.visibleFor),
                  ),
                ),
              ),
            ],
          ),
        );
      },
    ));
  }
}

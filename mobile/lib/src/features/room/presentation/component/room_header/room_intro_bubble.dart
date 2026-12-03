import 'dart:async';

import 'package:flutter/material.dart';
import 'package:general/src/core/index.dart';

/// How long the room's intro stays under the room rank after the user comes in.
const Duration kRoomIntroBubbleFor = Duration(seconds: 10);

/// The intro the bubble shows: the one the owner just edited in this session, else the one the server sent on entry.
String roomIntroText(Object? edited, String? sent) {
  final fresh = (edited ?? '').toString().trim();
  return fresh.isNotEmpty ? fresh : (sent ?? '').trim();
}

/// The room's intro (what the owner wrote in the room data), shown once right above the room rank (at [RoomIntroAnchor]) when the user enters, and gone after
/// [kRoomIntroBubbleFor]. It is never a line of the chat: the room data screen keeps it for whoever wants to read it again.
/// The clock starts when there is a text to read (the enter-room answer can land after the header is built).
class RoomIntroBubble extends StatefulWidget {
  const RoomIntroBubble({super.key, required this.text, this.visibleFor = kRoomIntroBubbleFor});

  final String text;
  final Duration visibleFor;

  @override
  State<RoomIntroBubble> createState() => _RoomIntroBubbleState();
}

class _RoomIntroBubbleState extends State<RoomIntroBubble> {
  Timer? _timer;
  bool _expired = false;

  bool get _hasText => widget.text.trim().isNotEmpty;

  @override
  void initState() {
    super.initState();
    _startClock();
  }

  @override
  void didUpdateWidget(RoomIntroBubble old) {
    super.didUpdateWidget(old);
    _startClock();
  }

  void _startClock() {
    if (_timer != null || _expired || !_hasText) return;
    _timer = Timer(widget.visibleFor, () {
      if (mounted) setState(() => _expired = true);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (!_hasText || _expired) return const SizedBox.shrink();
    final rtl = Directionality.of(context) == TextDirection.rtl;
    // Follows the anchor in the header (right above the room rank), but is drawn where it is built: in the layer over the seats,
    // out of the click's way.
    return CompositedTransformFollower(
      link: roomIntroLink,
      showWhenUnlinked: false,
      targetAnchor: rtl ? Alignment.topRight : Alignment.topLeft,
      followerAnchor: rtl ? Alignment.bottomRight : Alignment.bottomLeft,
      child: IgnorePointer(
        child: Padding(
          padding: EdgeInsets.only(bottom: AppSpace.xs.h),
          child: ConstrainedBox(
            constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.7),
            child: Container(
              padding: context.paddingSymmetric(vertical: 4.0, horizontal: 10.0),
              decoration: BoxDecoration(
                color: ColorManager.black.withValues(alpha: 0.4),
                borderRadius: BorderRadius.circular(AppRadius.lg.r),
              ),
              child: Text(
                widget.text.trim(),
                maxLines: 3,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(color: ColorManager.white, fontSize: AppText.minSize.sp),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Where the intro bubble hangs: a point of no height right above the room rank, in the header. The bubble itself is drawn in the layer over the
/// seats (it is the room foreground's child), so the seats neither move for it nor cover it.
final LayerLink roomIntroLink = LayerLink();

class RoomIntroAnchor extends StatelessWidget {
  const RoomIntroAnchor({super.key});

  @override
  Widget build(BuildContext context) =>
      CompositedTransformTarget(link: roomIntroLink, child: const SizedBox(width: double.infinity, height: 0));
}

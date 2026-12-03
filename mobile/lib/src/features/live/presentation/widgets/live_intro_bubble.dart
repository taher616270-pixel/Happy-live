import 'dart:async';

import 'package:general/src/core/index.dart';

/// How long the broadcast's intro stays above the rank chip after the user comes in.
const Duration kLiveIntroBubbleFor = Duration(seconds: 10);

/// The broadcast's intro (what the host wrote), shown once above the rank chip when the user enters, and gone after [visibleFor]. It is never
/// a line of the chat. The clock starts when there is a text to read (the enter answer can land after the header is built).
class LiveIntroBubble extends StatefulWidget {
  const LiveIntroBubble({super.key, required this.text, this.visibleFor = kLiveIntroBubbleFor});

  final String text;
  final Duration visibleFor;

  @override
  State<LiveIntroBubble> createState() => _LiveIntroBubbleState();
}

class _LiveIntroBubbleState extends State<LiveIntroBubble> {
  Timer? _timer;
  bool _expired = false;

  bool get _hasText => widget.text.trim().isNotEmpty;

  @override
  void initState() {
    super.initState();
    _startClock();
  }

  @override
  void didUpdateWidget(LiveIntroBubble old) {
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
    final show = _hasText && !_expired;
    return AnimatedSize(
      duration: const Duration(milliseconds: 200),
      alignment: AlignmentDirectional.topStart,
      child: show
          ? Padding(
              padding: EdgeInsets.only(bottom: AppSpace.xs.h),
              child: ConstrainedBox(
                constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.7),
                child: Container(
                  padding: context.paddingSymmetric(vertical: AppSpace.xs, horizontal: AppSpace.md),
                  decoration: BoxDecoration(
                    color: AppRole.textSecondary.withValues(alpha: 0.25),
                    borderRadius: BorderRadius.circular(AppRadius.lg.r),
                  ),
                  child: Text(
                    widget.text.trim(),
                    maxLines: 3,
                    overflow: TextOverflow.ellipsis,
                    style: context.bodySmall.colorExt(AppRole.onDark).size(AppText.minSize),
                  ),
                ),
              ),
            )
          : const SizedBox.shrink(),
    );
  }
}

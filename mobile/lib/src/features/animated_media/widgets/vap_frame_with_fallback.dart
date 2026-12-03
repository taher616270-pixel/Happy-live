import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';

/// A frame the server declares `vap`, drawn so that a file that is not VAP still shows something: the VAP player first, and when it cannot play the
/// file the same file as a plain video, and when that fails too the still [stillUrl] (when there is one). When nothing plays, [onNoFrame] runs once and
/// the owner gives the card its own background; the frame itself draws nothing.
class VapFrameWithFallback extends StatefulWidget {
  const VapFrameWithFallback({
    super.key,
    required this.url,
    required this.width,
    required this.onNoFrame,
    this.stillUrl,
  });

  final String url;
  final double width;
  final String? stillUrl;
  final VoidCallback onNoFrame;

  @override
  State<VapFrameWithFallback> createState() => VapFrameWithFallbackState();
}

enum VapFrameStage { vap, video, still, none }

class VapFrameWithFallbackState extends State<VapFrameWithFallback> {
  VapFrameStage _stage = VapFrameStage.vap;

  /// The stage that is drawn now.
  @visibleForTesting
  VapFrameStage get stage => _stage;

  /// A player reports that it failed: only the player that is drawn now moves the frame on; a late report of one that is gone is ignored.
  @visibleForTesting
  void reportFailure(VapFrameStage failed) => _next(failed);

  void _next(VapFrameStage failed) {
    if (!mounted || _stage != failed) return;
    var to = switch (failed) {
      VapFrameStage.vap => VapFrameStage.video,
      VapFrameStage.video => VapFrameStage.still,
      _ => VapFrameStage.none,
    };
    if (to == VapFrameStage.still && (widget.stillUrl ?? '').isEmpty) to = VapFrameStage.none;
    setState(() => _stage = to);
    if (to == VapFrameStage.none) widget.onNoFrame();
  }

  @override
  Widget build(BuildContext context) {
    switch (_stage) {
      case VapFrameStage.vap:
        return CachedVapWidget(isLoop: true, url: widget.url, width: widget.width, pauseWhenHidden: true, detectError: () => _scheduleNext(VapFrameStage.vap));
      case VapFrameStage.video:
        return CacheVideoWidget(videoUrl: widget.url, width: widget.width, isReels: true, detectError: () => _scheduleNext(VapFrameStage.video));
      case VapFrameStage.still:
        return ImageViewWidget(
          url: widget.stillUrl!,
          boxFit: BoxFit.cover,
          width: widget.width,
          hideStates: false,
          isStopLoadingAndError: false,
          detectError: () => _scheduleNext(VapFrameStage.still),
        );
      case VapFrameStage.none:
        return const SizedBox.shrink();
    }
  }

  /// The players call back from inside their own build or load: the swap waits for the frame to end.
  void _scheduleNext(VapFrameStage failed) => WidgetsBinding.instance.addPostFrameCallback((_) => _next(failed));
}

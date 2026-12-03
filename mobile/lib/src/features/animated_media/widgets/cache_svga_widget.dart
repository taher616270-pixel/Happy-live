import 'package:flutter_svga/flutter_svga.dart';
import 'package:general/src/features/animated_media/cache/svga_movie_cache.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/animated_media/clip_outcome_signal.dart';
import 'package:shimmer/shimmer.dart';
import 'package:visibility_detector/visibility_detector.dart';

class CacheSvgaWidget extends StatefulWidget {
  final String url;
  final double? height, width;

  /// One pass and stop, instead of looping forever.
  ///
  /// A property of the CLIP, unrelated to gifts: the super-boom explosion, the
  /// mall-bag preview and the flying lucky candy are all one-shot and none of
  /// them is a gift. This used to be the same flag as [ownsGiftQueue], so
  /// anything that only wanted to play once had to claim the gift queue to get
  /// it — and then advanced that queue when it ended.
  final bool playOnce;

  /// Whether this instance may report the clip's ending to
  /// [ClipOutcomeSignal], and so advance the gift queue.
  ///
  /// True only for the clip `features/gift`'s overlay mounts for the gift at
  /// the head of that queue. Every other svga in the app — a rank medal, a
  /// seat frame, a VIP card, a room emoji, a gift ICON drawn through
  /// [ImageViewWidget] — is a bystander and must stay silent.
  final bool ownsGiftQueue;

  final BoxFit? boxFit;
  final bool? isNeedLoading;
  final BoxShape? shape;
  final double? radius;
  final bool hideLoadingAndError;
  final void Function()? detectError;
  final bool hideStates;
  final bool isAsset;

  /// When true, the looping animation is paused while the widget is off-screen
  /// or the app is backgrounded, and resumed when visible + foregrounded.
  /// Only honored for the looping case ([playOnce] == false); a one-shot clip
  /// is never gated. Defaults to false so gift / emoji / boom instances are
  /// unaffected.
  final bool pauseWhenHidden;

  /// Runs once when a one-shot clip reaches its end (a looping clip never ends).
  final VoidCallback? onPlaybackCompleted;

  /// Silent playback: the clip's audio tracks are held at volume 0.
  final bool muted;

  /// Sound on the first pass of a looping clip only; it is muted once the
  /// first pass ends and the picture keeps looping. Ignored when [muted].
  final bool soundOnce;

  const CacheSvgaWidget({
    required this.url,
    this.onPlaybackCompleted,
    this.height,
    this.boxFit,
    this.width,
    this.isNeedLoading,
    this.shape,
    this.radius,
    this.detectError,
    this.playOnce = false,
    this.ownsGiftQueue = false,
    this.hideLoadingAndError = true,
    this.hideStates = true,
    this.isAsset = false,
    this.pauseWhenHidden = false,
    this.muted = false,
    this.soundOnce = false,
    super.key,
  }) : assert(
          !ownsGiftQueue || playOnce,
          'a looping clip never ends, so it can never release the queue it '
          'claims: an owner is always one-shot',
        );

  @override
  CacheSvgaWidgetState createState() => CacheSvgaWidgetState();
}

class CacheSvgaWidgetState extends State<CacheSvgaWidget>
    with TickerProviderStateMixin {
  SVGAAnimationController? _animationController;

  final ValueNotifier<bool> _isLoading = ValueNotifier(true);
  final ValueNotifier<String?> _isError = ValueNotifier(null);
  bool _isDisposed = false;

  // ---- Looping-frame gating (only when widget.pauseWhenHidden == true) ----
  late final GlobalKey _visibilityKey =
      GlobalKey(debugLabel: 'svga_frame_gate');
  bool _isVisible = true;
  bool _isRepeating = false;
  bool _soundSpent = false;

  @visibleForTesting
  SVGAAnimationController? get debugController => _animationController;

  bool get _gateEnabled => widget.pauseWhenHidden && !widget.playOnce;

  @override
  void initState() {
    super.initState();
    if (_gateEnabled) {
      AppLifecycleSignal.isForeground.addListener(_applyGate);
    }
    _loadSvga();
  }

  @override
  void didUpdateWidget(CacheSvgaWidget oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.url != oldWidget.url) {
      _loadSvga();
    } else if (widget.muted != oldWidget.muted) {
      _animationController?.muted = widget.muted;
    }
  }

  Future<void> _loadSvga() async {
    if (_isDisposed) return;

    _isLoading.value = true;
    _isError.value = null;

    try {
      final MovieEntity? movie;

      if (widget.isAsset) {
        movie = await SvgaMovieCache.instance.loadFromAsset(widget.url);
      } else {
        final url = widget.url.contains('https')
            ? widget.url
            : EndPoints.getImage(widget.url);
        movie = await SvgaMovieCache.instance.loadFromUrl(url);
      }

      if (movie != null) {
        _disposeAnimationController();

        if (_isDisposed) return;

        _soundSpent = false;
        _animationController = SVGAAnimationController(vsync: this)
          ..muted = widget.muted
          ..videoItem = movie;

        if (widget.playOnce) {
          _animationController?.forward().whenComplete(() {
            widget.onPlaybackCompleted?.call();
            if (widget.ownsGiftQueue) {
              ClipOutcomeSignal.handler?.onSvgaFinished();
            }
            _animationController?.videoItem = null;
          });
        } else if (_gateEnabled) {
          // Start (or stay paused) according to current visibility + lifecycle.
          _isRepeating = false;
          _applyGate();
        } else {
          _loop(_animationController!);
        }

        if (mounted) _isLoading.value = false;
      } else {
        _handleLoadFailure("svga_file_not_found");
      }
    } catch (error) {
      _handleLoadFailure("failed_to_load_svga");
    }
  }

  void _handleLoadFailure(String message) {
    // Same guard the success path has always had. Without it every other svga
    // in the app — rank medals, seat frames, VIP cards, daily prizes, room
    // emojis: 40 of the 44 call sites — advanced the gift queue the moment it
    // failed to download, dropping the paid-for gift at the head.
    if (widget.ownsGiftQueue) ClipOutcomeSignal.handler?.onSvgaFinished();
    if (mounted) {
      _isLoading.value = false;
      widget.detectError?.call();
      _isError.value = message;
    }
  }

  /// Resume the loop when visible + foregrounded, pause it otherwise.
  /// Never touches a one-shot clip (guarded by [_gateEnabled], which is false
  /// when [CacheSvgaWidget.playOnce] is true). Idempotent: guarded by
  /// [_isRepeating] so we never double-start or get stuck stopped.
  void _applyGate() {
    if (!_gateEnabled || _isDisposed) return;
    final controller = _animationController;
    if (controller == null) return;

    final shouldRun = _isVisible && AppLifecycleSignal.isForeground.value;

    if (shouldRun) {
      if (!_isRepeating) {
        _isRepeating = true;
        _loop(controller);
      }
    } else {
      if (_isRepeating) {
        _isRepeating = false;
      }
      // stop() halts ticking without clearing; last frame stays painted
      // because SVGAImage uses clearsAfterStop: false.
      controller.stop();
    }
  }

  /// Loops the clip. With [soundOnce] the first pass runs on its own and the
  /// audio is muted when it completes; a pause (the gate) before that leaves
  /// the value short of the end, so the sound stays until a pass is finished.
  void _loop(SVGAAnimationController controller) {
    if (!widget.soundOnce || widget.muted || _soundSpent) {
      controller.repeat();
      return;
    }
    controller.forward(from: controller.value >= 1 ? 0 : controller.value).whenComplete(() {
      if (_isDisposed || !identical(controller, _animationController)) return;
      if (controller.value < 1) return;
      _soundSpent = true;
      controller.muted = true;
      controller.repeat();
    });
  }

  void _disposeAnimationController() {
    _animationController?.stop();
    _animationController?.dispose();
    _animationController = null;
    _isRepeating = false;
  }

  @override
  void dispose() {
    _isDisposed = true;
    if (widget.pauseWhenHidden) {
      AppLifecycleSignal.isForeground.removeListener(_applyGate);
    }
    _disposeAnimationController();
    _isLoading.dispose();
    _isError.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: _isLoading,
      builder: (context, isLoading, child) {
        if (isLoading &&
            (widget.hideLoadingAndError ||
                widget.hideStates)) {
          return widget.isNeedLoading == true
              ? Shimmer.fromColors(
                  baseColor: ColorManager.role.shimmerBase,
                  highlightColor: ColorManager.role.shimmerHighlight,
                  child: Container(
                    height: widget.height ?? 200,
                    width: widget.width ?? 200,
                    decoration: BoxDecoration(
                      shape: widget.shape ?? BoxShape.rectangle,
                      color: ColorManager.role.shimmerBase,
                      borderRadius: widget.shape == BoxShape.circle
                          ? null
                          : BorderRadius.circular(widget.radius ?? 0),
                    ),
                  ),
                )
              : SizedBox(
                  height: widget.height ?? 200,
                  width: widget.width ?? 200,
                );
        }

        return ValueListenableBuilder<String?>(
          valueListenable: _isError,
          builder: (context, isError, child) {
            if (isError != null &&
                (widget.hideLoadingAndError ||
                    widget.hideStates)) {
              return SizedBox(
                height: widget.height ?? 200,
                width: widget.width ?? 200,
              );
            }

            if (_isDisposed || _animationController == null) {
              return const SizedBox();
            }

            final Widget image = SizedBox(
              height: widget.height,
              width: widget.width,
              child: RepaintBoundary(
                child: SVGAImage(
                  _animationController!,
                  fit: widget.boxFit ?? BoxFit.contain,
                  clearsAfterStop: false,
                ),
              ),
            );

            if (!_gateEnabled) return image;

            return VisibilityDetector(
              key: _visibilityKey,
              onVisibilityChanged: (info) {
                if (_isDisposed) return;
                final visible = info.visibleFraction > 0;
                if (visible == _isVisible) return;
                _isVisible = visible;
                _applyGate();
              },
              child: image,
            );
          },
        );
      },
    );
  }
}

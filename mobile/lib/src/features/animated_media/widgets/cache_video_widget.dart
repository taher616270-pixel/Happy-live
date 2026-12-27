import 'dart:io';
import 'package:general/src/features/animated_media/cache/video_cache_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/clip_outcome_signal.dart';
import 'package:video_player/video_player.dart';

class CacheVideoWidget extends StatefulWidget {
  final String videoUrl;
  final double? height, width;

  /// One pass and then tear down: watch for the end of the clip, pause it and
  /// release the native player instead of leaving it parked on the last frame.
  ///
  /// A property of the CLIP, unrelated to gifts — the super-boom explosion and
  /// the mall-bag preview are both one-shot mp4s and neither is a gift. This
  /// used to be the same flag as [ownsGiftQueue], so anything that only wanted
  /// its video to end had to claim the gift queue to get it, and then advanced
  /// that queue when it ended.
  final bool playOnce;

  /// Whether this instance may report the clip's outcome to
  /// [ClipOutcomeSignal], and so advance the gift queue.
  ///
  /// True only for the clip `features/gift`'s overlay mounts for the gift at
  /// the head of that queue. Every other mp4 in the app is a bystander and
  /// must stay silent.
  final bool ownsGiftQueue;

  final bool isReels;

  /// Start over when the clip ends (a reel always does).
  final bool loop;

  /// Silent playback: a decorative clip (the entrance banner) must not put
  /// its soundtrack over the room.
  final bool muted;

  /// Sound on the first pass of a looping clip only: the volume drops to 0 when
  /// the clip starts over and the picture goes on looping. Ignored when [muted].
  final bool soundOnce;
  final void Function()? detectError;

  /// Runs once when a one-shot clip reaches its end (needs [playOnce]).
  final VoidCallback? onPlaybackCompleted;

  /// Tests hand the clip file over without the download cache.
  @visibleForTesting
  static Future<File?> Function(String url)? fileResolver;

  const CacheVideoWidget({
    required this.videoUrl,
    this.onPlaybackCompleted,
    this.height,
    this.width,
    this.detectError,
    this.playOnce = false,
    this.ownsGiftQueue = false,
    this.isReels = false,
    this.loop = false,
    this.muted = false,
    this.soundOnce = false,
    super.key,
  }) : assert(
          !ownsGiftQueue || playOnce,
          'a clip nobody watches for the end of can never release the queue it '
          'claims: an owner is always one-shot',
        );

  /// Whether the player starts over when the clip ends: a reel always does, any other clip only when
  /// asked to loop and not to play once.
  static bool shouldLoop({required bool isReels, required bool loop, required bool playOnce}) =>
      isReels || (loop && !playOnce);

  /// What an initialised controller is told before it plays: a reel starts from the top, a clip that
  /// [shouldLoop] starts over, a muted one is silent.
  @visibleForTesting
  static void applyPlaybackSettings(
    VideoPlayerController controller, {
    required bool isReels,
    required bool loop,
    required bool playOnce,
    required bool muted,
  }) {
    if (isReels) controller.seekTo(Duration.zero);
    if (shouldLoop(isReels: isReels, loop: loop, playOnce: playOnce)) controller.setLooping(true);
    if (muted) controller.setVolume(0);
  }

  /// The playback position going back means the clip started over.
  @visibleForTesting
  static bool startedOver(Duration last, Duration now) => now < last;

  /// True when [soundOnce] applies: audible, and the clip starts over.
  @visibleForTesting
  static bool soundOnceApplies({required bool soundOnce, required bool muted, required bool isReels, required bool loop, required bool playOnce}) =>
      soundOnce && !muted && shouldLoop(isReels: isReels, loop: loop, playOnce: playOnce);

  @override
  CacheVideoWidgetState createState() => CacheVideoWidgetState();
}

class CacheVideoWidgetState extends State<CacheVideoWidget> {
  final VideoAssetCacheManager _videoCacheManager = VideoAssetCacheManager();
  late final ValueNotifier<bool> _isLoading;
  late final ValueNotifier<String?> _isError;
  bool _isDisposed = false;

  // Each widget instance OWNS its controller. The previous shared static
  // controller leaked a native player on every gift/emoji swap (new controller
  // overwrote the old one with no dispose) and made every on-screen instance
  // render the same video. Ownership rule: whoever removes the controller from
  // [_controller] is responsible for disposing it — _initializeVideoPlayer on
  // replacement, _onVideoEnd at natural end, dispose() on unmount.
  VideoPlayerController? _controller;
  // Prevents _handleVideoPlayback from re-entering _onVideoEnd: the position
  // listener keeps firing with position >= duration after the video ends.
  bool _videoEnded = false;

  @override
  void initState() {
    super.initState();
    _isLoading = ValueNotifier(false);
    _isError = ValueNotifier(null);
    _loadVideo();
  }

  @override
  void didUpdateWidget(CacheVideoWidget oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.videoUrl != oldWidget.videoUrl) {
      _loadVideo();
    }
  }

  Future<void> _loadVideo() async {
    final url = widget.videoUrl.contains('https')
        ? widget.videoUrl
        : EndPoints.getImage(widget.videoUrl);

    _isLoading.value = true;
    _isError.value = null;
    File? videoFile;

    try {
      // The web has no disk cache: dart:io File operations throw
      // UnsupportedError there, so every mp4 gift silently failed to load
      // and drew nothing. On the web the player streams the clip from its
      // address instead, as CacheImageWidget already does for pictures.
      if (kIsWeb) {
        await _initializeVideoPlayer(
          VideoPlayerController.networkUrl(Uri.parse(url)),
        );
        return;
      }

      videoFile = await (CacheVideoWidget.fileResolver ?? _videoCacheManager.getCachedAsset)(url);

      if (_isDisposed) return;

      if (videoFile != null) {
        await _initializeVideoPlayer(VideoPlayerController.file(videoFile));
      } else {
        // The end-of-clip path below has always been gated; the two failure
        // paths were not, so an emoji or a profile background that could not be
        // fetched advanced the gift queue and dropped the gift at its head.
        // Same guard, same reason.
        if (widget.ownsGiftQueue) {
          ClipOutcomeSignal.handler?.onVideoFileMissing();
        }
        widget.detectError?.call();

        _isError.value = "video_file_not_found.";
      }
    } catch (error) {
      if (widget.ownsGiftQueue) {
        ClipOutcomeSignal.handler?.onVideoLoadFailed();
      }
      widget.detectError?.call();

      _isError.value = "failed_to_load_video_file.";
      Methods.printLog("error_loading_video_file: $error");
    } finally {
      _isLoading.value = false;
    }
  }

  Future<void> _initializeVideoPlayer(VideoPlayerController controller) async {
    // Replacing (emoji swap / url change): dispose the previous controller
    // BEFORE creating the new one so native players never accumulate.
    final old = _controller;
    if (old != null) {
      _controller = null;
      old.removeListener(_handleVideoPlayback);
      old.removeListener(_handleSoundOnce);
      await old.dispose();
    }

    try {
      await controller.initialize();
    } catch (_) {
      await controller.dispose();
      rethrow; // _loadVideo's catch reports the failure and the error state.
    }

    if (_isDisposed || !mounted) {
      // Widget went away during the async init — don't leak the player.
      await controller.dispose();
      return;
    }

    CacheVideoWidget.applyPlaybackSettings(controller, isReels: widget.isReels, loop: widget.loop, playOnce: widget.playOnce, muted: widget.muted || kIsWeb);

    _videoEnded = false;
    _controller = controller;

    if (widget.playOnce) {
      controller.addListener(_handleVideoPlayback);
    }
    if (CacheVideoWidget.soundOnceApplies(soundOnce: widget.soundOnce, muted: widget.muted, isReels: widget.isReels, loop: widget.loop, playOnce: widget.playOnce)) {
      _lastPosition = Duration.zero;
      controller.addListener(_handleSoundOnce);
    }
    // Mount the player first, then play: iOS Safari refuses play() for a
    // video element that is not on screen yet, and for one whose mute has
    // not landed (this clip carries an audio track). Desktop Chrome allows
    // both, which is why the gift animated there and never on iPhone.
    setState(() {});
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (_isDisposed || !mounted || !identical(_controller, controller)) return;
      if (kIsWeb || widget.muted) {
        try {
          await controller.setVolume(0);
        } catch (_) {}
      }
      try {
        await controller.play();
      } catch (_) {
        // One muted retry: a rejected first play must not leave the gift
        // parked invisible until the queue stall watchdog drops it.
        try {
          await controller.setVolume(0);
          await controller.play();
        } catch (error) {
          Methods.printLog("error_playing_video: $error");
        }
      }
    });
  }

  Duration _lastPosition = Duration.zero;

  /// The position going back means the clip started over: the one sound pass is done.
  void _handleSoundOnce() {
    final controller = _controller;
    if (controller == null) return;
    final position = controller.value.position;
    if (CacheVideoWidget.startedOver(_lastPosition, position)) {
      controller.removeListener(_handleSoundOnce);
      controller.setVolume(0);
      return;
    }
    _lastPosition = position;
  }

  void _handleVideoPlayback() {
    final controller = _controller;
    if (controller == null || !mounted || _videoEnded) return;

    if (controller.value.position >= controller.value.duration) {
      _videoEnded = true;
      _onVideoEnd(controller);
    }
  }

  Future<void> _onVideoEnd(VideoPlayerController controller) async {
    final ownsGiftQueue = widget.ownsGiftQueue;
    final onCompleted = widget.onPlaybackCompleted;
    controller.removeListener(_handleVideoPlayback);
    await controller.pause();

    // The microtask hop is unconditional: it is what orders the teardown below
    // after the current frame, whether or not anyone is listening for the end.
    await Future.microtask(() {
      if (ownsGiftQueue) ClipOutcomeSignal.handler?.onVideoEnded();
      onCompleted?.call();
    });

    // Only release if we still own it: on replacement/unmount the remover
    // already disposed it (never dispose the same controller twice).
    if (identical(_controller, controller)) {
      _controller = null;
      if (mounted && !_isDisposed) setState(() {});
      await controller.dispose();
    }
  }

  /// Method to play the video
  void play() {
    final controller = _controller;
    if (controller != null && controller.value.isInitialized) {
      controller.play();
    }
  }

  /// Method to pause the video
  void pause() {
    final controller = _controller;
    if (controller != null && controller.value.isInitialized) {
      controller.pause();
    }
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: _isLoading,
      builder: (context, isLoading, child) {
        if (isLoading) {
          return const SizedBox();
        }

        return ValueListenableBuilder<String?>(
          valueListenable: _isError,
          builder: (context, isError, child) {
            if (isError != null) {
              return const SizedBox();
            }
            final controller = _controller;
            if (controller == null || !controller.value.isInitialized) {
              return const SizedBox();
            }
            return SizedBox(
              width: widget.width,
              height: widget.height,
              child: AspectRatio(
                aspectRatio: controller.value.aspectRatio,
                child: (widget.isReels == true)
                    ? VideoPlayer(controller, key: widget.key)
                    : VideoPlayer(controller),
              ),
            );
          },
        );
      },
    );
  }

  @override
  void dispose() {
    _isDisposed = true;
    final controller = _controller;
    _controller = null;
    if (controller != null) {
      controller.removeListener(_handleVideoPlayback);
      controller.removeListener(_handleSoundOnce);
      // dispose() can't await; fire-and-forget release is the standard
      // State.dispose pattern and fully frees the native player.
      controller.dispose();
    }
    _isLoading.dispose();
    _isError.dispose();
    super.dispose();
  }
}

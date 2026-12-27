import 'dart:io';
import 'package:alpha_player_plugin/alpha_player_simple_view.dart';
import 'package:alpha_player_plugin/alpha_player_view.dart';
import 'package:general/src/features/animated_media/cache/alpha_cache_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/animated_media/clip_outcome_signal.dart';
import 'package:general/src/features/animated_media/widgets/alpha_web_view.dart';
import 'package:visibility_detector/visibility_detector.dart';

class CacheAlphaWidget extends StatefulWidget {
  final String url;
  final double? height, width;
  final bool? isLoop;
  final void Function()? detectError;

  /// Whether this instance may report the clip's outcome to
  /// [ClipOutcomeSignal], and so advance the gift queue.
  ///
  /// True only for the clip `features/gift`'s overlay mounts for the gift at
  /// the head of that queue. This player had no such flag: it reported on
  /// every instance, so a room emoji or a super-boom explosion playing out
  /// dropped the gift the user had just paid for. Defaults to false - a
  /// bystander stays silent.
  ///
  /// One-pass-versus-loop is [isLoop] and nothing to do with this: the two
  /// questions were never fused in this player, which is why it needs a rename
  /// and not a split. [onPlaybackCompleted] is the third, also separate: a
  /// caller can need the teardown without owning the queue, which is exactly
  /// the super-boom case.
  final bool ownsGiftQueue;

  /// When true, the looping native player is paused while off-screen or the app
  /// is backgrounded, and resumed when visible + foregrounded. Only honored for
  /// looping instances ([isLoop] == true); non-loop (gift) instances are never
  /// gated. Defaults to false so gift instances are unaffected.
  final bool pauseWhenHidden;

  /// Called when a playback reaches its end, right before the gift queue is
  /// told the clip finished. The player knows only that it finished; what
  /// that means for the screen mounting it is the caller's business, so the
  /// caller passes the teardown instead of core reaching into a feature to do
  /// it (the room's super-boom overlay clears its own notifiers here).
  final VoidCallback? onPlaybackCompleted;

  /// Silent playback: the clip's soundtrack is held at volume 0 (Android; the
  /// iOS player reads the video track only and never plays a sound).
  final bool muted;

  /// Sound on the first pass of a looping clip only: it plays once with its
  /// sound, then goes on looping muted. Ignored when [muted].
  final bool soundOnce;

  /// Tests hand the clip file over without the download cache.
  @visibleForTesting
  static Future<File?> Function(String url)? fileResolver;

  const CacheAlphaWidget({
    required this.url,
    this.height,
    this.width,
    this.isLoop,
    this.detectError,
    this.ownsGiftQueue = false,
    this.pauseWhenHidden = false,
    this.onPlaybackCompleted,
    this.muted = false,
    this.soundOnce = false,
    super.key,
  });

  @override
  State<CacheAlphaWidget> createState() => _CacheAlphaWidgetState();
}

class _CacheAlphaWidgetState extends State<CacheAlphaWidget> {
  final AlphaAssetCacheManager _alphaCacheManager = AlphaAssetCacheManager();
  final ValueNotifier<bool> _isLoading = ValueNotifier(true);
  final ValueNotifier<bool?> _isError = ValueNotifier(null);

  String _cachedFilePath = '';
  bool _isDisposed = false;

  // ---- Looping-frame gating (only when widget.pauseWhenHidden && isLoop) ----
  late final GlobalKey _visibilityKey =
      GlobalKey(debugLabel: 'alpha_frame_gate');
  AlphaPlayerController? _alphaController;
  bool _isVisible = true;
  bool _isPaused = false;

  bool get _gateEnabled => widget.pauseWhenHidden && (widget.isLoop ?? false);

  bool _soundSpent = false;

  bool get _loops => widget.isLoop ?? false;

  /// True while a looping clip with [CacheAlphaWidget.soundOnce] has not yet
  /// played through once: that pass runs alone (not looping), with its sound.
  bool get _firstPassWithSound => widget.soundOnce && !widget.muted && _loops && !_soundSpent;

  /// Hands the playing view to the widget: the real platform view calls it once it started.
  
  @visibleForTesting
  void attachController(AlphaPlayerController controller) {
    if (_isDisposed) return;
    _alphaController = controller;
    if (!_gateEnabled) return;
    // A frame may finish starting while already hidden / backgrounded;
    // reflect current gate state immediately.
    _isPaused = false;
    _applyGate();
  }

  /// The end of a pass. The first pass of a [soundOnce] clip is not the end of
  /// the clip: it starts the same file again, looping and muted.
  
  @visibleForTesting
  void onPassCompleted() {
    if (_isDisposed) return;
    final controller = _alphaController;
    if (_firstPassWithSound && controller != null) {
      _soundSpent = true;
      controller.start(_cachedFilePath, isLooping: true, muted: true);
      return;
    }
    widget.onPlaybackCompleted?.call();
    if (widget.ownsGiftQueue) {
      ClipOutcomeSignal.handler?.onAlphaCompleted(isStale: () => _isDisposed);
    }
  }

  @override
  void initState() {
    super.initState();
    if (_gateEnabled) {
      AppLifecycleSignal.isForeground.addListener(_applyGate);
    }
    if (kIsWeb) {
      // No native alpha player or disk cache on the web: AlphaWebView
      // streams and composites the clip in build.
    } else if (widget.url.isNotEmpty) {
      _loadFile();
    } else {
      widget.detectError?.call();
      _isError.value = true;
    }
  }

  /// Resume the native loop when visible + foregrounded, pause it otherwise.
  /// Only runs for looping frame instances ([_gateEnabled]); gift (non-loop)
  /// instances never reach here. Idempotent via [_isPaused].
  void _applyGate() {
    if (!_gateEnabled || _isDisposed) return;
    final controller = _alphaController;
    if (controller == null) return;

    final shouldRun = _isVisible && AppLifecycleSignal.isForeground.value;

    if (shouldRun) {
      if (_isPaused) {
        _isPaused = false;
        controller.resume();
      }
    } else {
      if (!_isPaused) {
        _isPaused = true;
        controller.pause();
      }
    }
  }

  Future<void> _loadFile() async {
    final url = widget.url.contains('https')
        ? widget.url
        : EndPoints.getImage(widget.url);

    _isLoading.value = true;
    _isError.value = null;

    try {
      final file = await (CacheAlphaWidget.fileResolver ?? _alphaCacheManager.getProcessedVideoFile)(url);

      if (_isDisposed) return;

      if (file != null && await file.exists()) {
        _cachedFilePath = file.path;
        _isError.value = null;
      } else {
        _handleLoadError('[AlphaWidget Error] Asset not found');
      }
    } catch (e) {
      _handleLoadError('[AlphaWidget Error] $e');
    } finally {
      if (!_isDisposed) _isLoading.value = false;
    }
  }

  void _handleLoadError(String log) {
    widget.detectError?.call();
    _isError.value = true;
    Methods.printLog(log);
    if (widget.ownsGiftQueue) {
      ClipOutcomeSignal.handler?.onAlphaLoadFailed(isStale: () => _isDisposed);
    }
  }

  @override
  void didUpdateWidget(CacheAlphaWidget oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.url != oldWidget.url) {
      _soundSpent = false;
      _loadFile();
    } else if (widget.muted != oldWidget.muted) {
      _alphaController?.setMuted(widget.muted || _soundSpent);
    }
  }

  @override
  void dispose() {
    _isDisposed = true;
    if (widget.pauseWhenHidden) {
      AppLifecycleSignal.isForeground.removeListener(_applyGate);
    }
    _alphaController = null;
    _isLoading.dispose();
    _isError.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (kIsWeb) {
      final url = widget.url.contains('https')
          ? widget.url
          : EndPoints.getImage(widget.url);
      return AlphaWebView(
        url: url,
        width: widget.width,
        height: widget.height,
        loop: _loops && !_firstPassWithSound,
        onCompleted: onPassCompleted,
        detectError: widget.detectError,
      );
    }
    return ValueListenableBuilder<bool>(
      valueListenable: _isLoading,
      builder: (_, isLoading, __) {
        if (isLoading) return const SizedBox.shrink();

        return ValueListenableBuilder<bool?>(
          valueListenable: _isError,
          builder: (_, isError, __) {
            if (isError == true || _isDisposed || _cachedFilePath.isEmpty) {
              return const SizedBox.shrink();
            }

            final Widget player = AlphaPlayerSimpleView(
              path: _cachedFilePath,
              width: widget.width ?? MediaQuery.of(context).size.width,
              height: widget.height ?? MediaQuery.of(context).size.height,
              isLooping: _loops && !_firstPassWithSound,
              muted: widget.muted || _soundSpent,
              onStarted: attachController,
              onCompleted: (_) => onPassCompleted(),
            );

            if (!_gateEnabled) return player;

            return VisibilityDetector(
              key: _visibilityKey,
              onVisibilityChanged: (info) {
                if (_isDisposed) return;
                final visible = info.visibleFraction > 0;
                if (visible == _isVisible) return;
                _isVisible = visible;
                _applyGate();
              },
              child: player,
            );
          },
        );
      },
    );
  }

}
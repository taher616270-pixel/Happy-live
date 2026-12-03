import 'dart:async';
import 'dart:io';
import 'package:flutter_vap2/flutter_vap.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/clip_outcome_signal.dart';
import 'package:general/src/features/animated_media/cache/vap_cache_manager.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:visibility_detector/visibility_detector.dart';

class CachedVapWidget extends StatefulWidget {
  final String url;
  final double? height, width;
  final bool isLoop;

  /// Whether this instance may report the clip's outcome to
  /// [ClipOutcomeSignal], and so advance the gift queue.
  ///
  /// True only for the clip `features/gift`'s overlay mounts for the gift at
  /// the head of that queue. Every other vap in the app - a room emoji, a seat
  /// frame, a medal, a mall-bag preview - is a bystander and must stay silent:
  /// it was reporting too, so an emoji playing out in the room dropped the gift
  /// the user had just paid for.
  ///
  /// One-pass-versus-loop is [isLoop] and nothing to do with this.
  final bool ownsGiftQueue;

  final bool isReels;
  final void Function()? detectError;

  /// When true, the looping native player is stopped while off-screen or the
  /// app is backgrounded, and restarted when visible + foregrounded. Only
  /// honored for looping instances ([isLoop] == true); non-loop (gift)
  /// instances are never gated. Defaults to false so gift instances are
  /// unaffected.
  final bool pauseWhenHidden;

  /// Runs once when a one-shot clip reaches its end (a looping clip never ends).
  final VoidCallback? onPlaybackCompleted;

  /// Silent playback: the clip's soundtrack is held off.
  final bool muted;

  /// Sound on the first pass of a looping clip only: it plays once with its
  /// sound, then goes on looping muted. Ignored when [muted].
  final bool soundOnce;

  /// Tests hand the clip file over without the download cache.
  @visibleForTesting
  static Future<File?> Function(String url)? fileResolver;

  const CachedVapWidget({
    required this.url,
    this.onPlaybackCompleted,
    this.height,
    this.width,
    this.detectError,
    this.isLoop = false,
    this.ownsGiftQueue = false,
    this.isReels = false,
    this.pauseWhenHidden = false,
    this.muted = false,
    this.soundOnce = false,
    super.key,
  });

  @override
  CachedVapWidgetState createState() => CachedVapWidgetState();
}

class CachedVapWidgetState extends State<CachedVapWidget> {
  final VapAssetCacheManager _manager = VapAssetCacheManager();
  final ValueNotifier<bool> _isLoading = ValueNotifier(false);
  final ValueNotifier<bool?> _isError = ValueNotifier<bool?>(false);
  final ValueNotifier<bool> _hiddenVap = ValueNotifier(false);

  late String _cachedFilePath = '';
  VapViewController? _vapViewController;
  bool _isDisposed = false;

  // ---- Looping-frame gating (only when widget.pauseWhenHidden && isLoop) ----
  late final GlobalKey _visibilityKey = GlobalKey(debugLabel: 'vap_frame_gate');
  bool _isVisible = true;
  bool _isPlaying = false;

  bool get _gateEnabled => widget.pauseWhenHidden && widget.isLoop;

  bool _soundSpent = false;

  /// Which play the native answers belong to. A stopped play is answered too (vap 2.0.21 ends every `stopPlay` with `onVideoComplete`), so
  /// a new url or a gate stop moves this on and the answer of the older play is ignored: it must not hide the clip that follows or tell the
  /// gift queue that a gift which did not end has ended. Dispose does not move it: a clip that ends after dispose still reaches the queue.
  int _playGeneration = 0;

  /// True while a looping clip with [CachedVapWidget.soundOnce] has not yet
  /// played through once: that pass runs alone, with its sound.
  bool get _firstPassWithSound => widget.soundOnce && !widget.muted && widget.isLoop && !_soundSpent;

  /// Hands the playing view to the widget: the real platform view calls it on creation.
  
  @visibleForTesting
  void attachController(VapViewController controller) {
    _vapViewController = controller;
    if (_gateEnabled) {
      // A frame may finish creating while already hidden / backgrounded;
      // reflect the current gate state instead of always playing.
      _isPlaying = false;
      _applyGate();
      return;
    }
    final generation = _playGeneration;
    unawaited(_pass(controller, generation, _vapViewController!.playPath(_cachedFilePath)));
  }

  /// Waits for one play call and hands its answer to [_onPassEnd].
  Future<void> _pass(VapViewController controller, int generation, Future<Map<dynamic, dynamic>> play) async {
    Map<dynamic, dynamic>? answer;
    try {
      answer = await play;
    } catch (error, stack) {
      // the channel is gone with its view: the clip is over as far as this widget can tell
      logSwallowed(error, stack, 'CachedVapWidget._pass');
    }
    await _onPassEnd(controller, generation, answer);
  }

  /// The native could not play the file (a file that is not VAP: no `vapc` config, or a decoder that refuses it). A play that was replaced or whose view
  /// went away is answered as a failure too, with these two words: it is not a clip that failed.
  static bool _isFailure(Map<dynamic, dynamic>? answer) =>
      answer?['status'] == 'failure' && answer?['errorMsg'] != 'superseded' && answer?['errorMsg'] != 'disposed';

  /// The end of a pass. The first pass of a [soundOnce] clip is not the end of
  /// the clip: it turns the sound off and plays the loop that follows.
  Future<void> _onPassEnd(VapViewController controller, int generation, [Map<dynamic, dynamic>? answer]) async {
    if (generation != _playGeneration) return;
    if (_isFailure(answer)) {
      Methods.printLog('[VapWidget] The player could not play ${widget.url}: ${answer?['errorMsg']}');
      widget.detectError?.call();
      // A looping frame that cannot play shows nothing of its own and its owner takes over (the gate never reads a failure as an end).
      // A gift or a one-pass clip goes on as it always did: the failure ends it.
      if (_gateEnabled && !widget.ownsGiftQueue) {
        if (!_isDisposed) _isError.value = true;
        return;
      }
    }
    if (_firstPassWithSound) {
      if (_isDisposed) return;
      if (_gateEnabled && !_isPlaying) return;
      _soundSpent = true;
      await controller.setMute(true);
      await controller.setLoop(100);
      if (_isDisposed || generation != _playGeneration) return;
      unawaited(_pass(controller, generation, controller.playPath(_cachedFilePath)));
      return;
    }
    if (_gateEnabled) return;
    _vapViewController?.stop();
    _vapViewController = null;
    if (!_isDisposed) _hiddenVap.value = true;
    widget.onPlaybackCompleted?.call();

    if (widget.ownsGiftQueue) {
      ClipOutcomeSignal.handler?.onVapCompleted(clip: widget.url);
    }
  }

  @override
  void initState() {
    super.initState();
    if (_gateEnabled) {
      AppLifecycleSignal.isForeground.addListener(_applyGate);
    }
    if (widget.url.isNotEmpty) {
      _loadVap();
    } else {
      widget.detectError?.call();
      _isError.value = true;
      _reportLoadFailed();
    }
  }

  /// Only a gift clip owns the gift queue; see [CachedVapWidget.ownsGiftQueue].
  void _reportLoadFailed() {
    if (!widget.ownsGiftQueue) return;
    ClipOutcomeSignal.handler?.onVapLoadFailed();
  }

  /// Restart the native loop when visible + foregrounded, stop it otherwise.
  /// Only runs for looping frame instances ([_gateEnabled]); gift (non-loop)
  /// instances never reach here. VapViewController has no pause/resume, so the
  /// gate stops the player and re-plays the cached path on return. Idempotent
  /// via [_isPlaying].
  void _applyGate() {
    if (!_gateEnabled || _isDisposed) return;
    final controller = _vapViewController;
    if (controller == null || _cachedFilePath.isEmpty) return;

    final shouldRun = _isVisible && AppLifecycleSignal.isForeground.value;

    if (shouldRun) {
      if (!_isPlaying) {
        _isPlaying = true;
        // Loop-only replay: never wired to the gift-queue completion logic.
        final generation = _playGeneration;
        unawaited(_pass(controller, generation, controller.playPath(_cachedFilePath)));
      }
    } else {
      if (_isPlaying) {
        _isPlaying = false;
        _playGeneration++;
        controller.stop();
      }
    }
  }

  Future<void> _loadVap() async {
    final url = widget.url.contains('https')
        ? widget.url
        : EndPoints.getImage(widget.url);

    Methods.printLog('[VapWidget] Loading VAP: $url');

    _isLoading.value = true;
    _isError.value = null;

    File? file;

    try {
      file = await (CachedVapWidget.fileResolver ?? _manager.getCachedAsset)(url);

      if (_isDisposed) return;

      final fileExists = file != null && await file.exists();

      if (_isDisposed) return;

      if (fileExists) {
        _cachedFilePath = file.path;
        _isError.value = null;
        Methods.printLog('[VapWidget] VAP loaded successfully: $_cachedFilePath');
      } else {
        Methods.printLog('[VapWidget] VAP file not found or null');
        widget.detectError?.call();
        _isError.value = true;
        _reportLoadFailed();
      }
    } catch (e) {
      Methods.printLog('[VapWidget] Error loading VAP: $e');
      if (_isDisposed) return;
      widget.detectError?.call();
      _isError.value = true;
      _reportLoadFailed();
    } finally {
      if (!_isDisposed) _isLoading.value = false;
    }
  }

  @override
  void didUpdateWidget(CachedVapWidget oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.muted != oldWidget.muted) _vapViewController?.setMute(widget.muted);
    if (widget.url != oldWidget.url) {
      _playGeneration++;
      _vapViewController?.stop();
      _vapViewController = null;
      _isPlaying = false;
      _loadVap();
    }
  }

  @override
  void dispose() {
    _isDisposed = true;
    if (widget.pauseWhenHidden) {
      AppLifecycleSignal.isForeground.removeListener(_applyGate);
    }
    _isLoading.dispose();
    _isError.dispose();
    _hiddenVap.dispose();
    _vapViewController?.stop();
    _vapViewController = null;
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: _isLoading,
      builder: (context, isLoading, _) {
        if (isLoading) return const SizedBox.shrink();

        return _cachedFilePath.isEmpty
            ? const SizedBox()
            : ValueListenableBuilder<bool?>(
                valueListenable: _isError,
                builder: (context, isError, _) {
                  if (isError == true) {
                    return const SizedBox.shrink();
                  }

                  return ValueListenableBuilder<bool>(
                    valueListenable: _hiddenVap,
                    builder: (context, shouldHide, _) {
                      if (shouldHide) return const SizedBox.shrink();

                      final Widget player = SizedBox(
                        width: widget.width ?? double.infinity,
                        height: widget.height,
                        child: VapView(
                          scaleType: 0,
                          playLoop: widget.isLoop && !_firstPassWithSound ? 100 : 0,
                          muted: widget.muted,
                          onVapViewCreated: attachController,
                        ),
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
      },
    );
  }
}

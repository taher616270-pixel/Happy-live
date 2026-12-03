import 'package:general/src/components/list_layout/list_layout.dart';
import 'dart:developer';
import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/cache/svga_movie_cache.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:visibility_detector/visibility_detector.dart';

class ShowSVGA extends StatefulWidget {
  final double? width;
  final double? height;
  final String? url;
  final BoxFit? fit;
  final String? svgaAssetPath;
  final File? fileCacheSvga;
  final bool? isNeedToRepeat;
  final bool isPlaying;
  final bool isPhoto;
  final String? pngImg;

  /// When true, the looping animation is paused while the widget is off-screen
  /// or the app is backgrounded, and resumed when visible + foregrounded.
  /// Only honored for the repeating case ([isNeedToRepeat] != false); one-shot
  /// plays are never gated. Defaults to false so existing instances (e.g. the
  /// super-bomb bubble) keep their exact behavior.
  final bool pauseWhenHidden;

  /// Silent playback: the clip's audio tracks are held at volume 0.
  final bool muted;

  /// Sound on the first pass of a repeating clip only; muted after it ends.
  /// Ignored when [muted].
  final bool soundOnce;

  const ShowSVGA({
    super.key,
    this.width,
    this.height,
    this.url,
    this.svgaAssetPath,
    this.fileCacheSvga,
    this.fit,
    this.isNeedToRepeat,
    this.pngImg,
    this.isPlaying = true,
    this.isPhoto = false,
    this.pauseWhenHidden = false,
    this.muted = false,
    this.soundOnce = false,
  });

  @override
  ShowSVGAState createState() => ShowSVGAState();
}

class ShowSVGAState extends State<ShowSVGA> with TickerProviderStateMixin {
  late final SVGAAnimationController animationController;

  String? _lastAssetPath;
  String? _lastUrl;
  File? _lastFile;

  // ---- Looping gating (only when widget.pauseWhenHidden == true) ----
  late final GlobalKey _visibilityKey =
      GlobalKey(debugLabel: 'show_svga_gate');
  bool _isVisible = true;
  bool _isRepeating = false;
  bool _soundSpent = false;

  bool get _gateEnabled =>
      widget.pauseWhenHidden && widget.isNeedToRepeat != false;

  @override
  void initState() {
    super.initState();
    animationController = SVGAAnimationController(vsync: this);
    animationController.muted = widget.muted;
    if (_gateEnabled) {
      AppLifecycleSignal.isForeground.addListener(_applyGate);
    }
    _initSvgaController(
      url: widget.url,
      isNeedToRepeat: widget.isNeedToRepeat,
      svgaAssetPath: widget.svgaAssetPath,
      fileCacheSvga: widget.fileCacheSvga,
    );
  }

  @override
  void didUpdateWidget(ShowSVGA oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.muted != oldWidget.muted) animationController.muted = widget.muted;

    if (widget.isPlaying != oldWidget.isPlaying) {
      if (!widget.isPlaying) {
        _isRepeating = false;
        animationController.stop();
      } else {
        _initSvgaController(
          url: widget.url,
          isNeedToRepeat: widget.isNeedToRepeat,
          svgaAssetPath: widget.svgaAssetPath,
          fileCacheSvga: widget.fileCacheSvga,
        );
      }
    } else if (widget.svgaAssetPath != _lastAssetPath ||
        widget.fileCacheSvga?.path != _lastFile?.path ||
        widget.url != _lastUrl) {
      _initSvgaController(
        url: widget.url,
        isNeedToRepeat: widget.isNeedToRepeat,
        svgaAssetPath: widget.svgaAssetPath,
        fileCacheSvga: widget.fileCacheSvga,
      );
    }
  }

  @override
  void dispose() {
    if (widget.pauseWhenHidden) {
      AppLifecycleSignal.isForeground.removeListener(_applyGate);
    }
    animationController.dispose();
    super.dispose();
  }

  /// Resume the repeating animation when visible + foregrounded, stop it
  /// otherwise. Only runs for gated repeating instances ([_gateEnabled]);
  /// one-shot plays never reach here. Idempotent via [_isRepeating].
  void _applyGate() {
    if (!_gateEnabled || !mounted) return;
    if (!widget.isPlaying || animationController.videoItem == null) return;

    final shouldRun = _isVisible && AppLifecycleSignal.isForeground.value;

    if (shouldRun) {
      if (!_isRepeating) {
        _isRepeating = true;
        _loop();
      }
    } else {
      if (_isRepeating) {
        _isRepeating = false;
      }
      // stop() halts ticking without clearing; last frame stays painted
      // because SVGAImage uses clearsAfterStop: false.
      animationController.stop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final Widget content = SizedBox(
      width: widget.width,
      height: widget.height,
      child: widget.isPhoto == true
          ? (widget.pngImg != null && widget.pngImg!.trim().isNotEmpty
              ? Image.asset(
                  widget.pngImg!,
                  errorBuilder: (context, error, stackTrace) =>
                      const SizedBox.shrink(),
                )
              : const SizedBox.shrink())
          : RepaintBoundary(
              child: SVGAImage(
                animationController,
                fit: widget.fit ?? BoxFit.contain,
                clearsAfterStop: false,
              ),
            ),
    );

    if (!_gateEnabled) return content;

    return VisibilityDetector(
      key: _visibilityKey,
      onVisibilityChanged: (info) {
        if (!mounted) return;
        final visible = info.visibleFraction > 0;
        if (visible == _isVisible) return;
        _isVisible = visible;
        _applyGate();
      },
      child: content,
    );
  }

  Future<void> _initSvgaController({
    String? url,
    bool? isNeedToRepeat,
    String? svgaAssetPath,
    File? fileCacheSvga,
  }) async {
    try {
      animationController.videoItem = null;

      MovieEntity? videoItem;

      if (svgaAssetPath != null && svgaAssetPath != _lastAssetPath) {
        videoItem = await SvgaMovieCache.instance.loadFromAsset(svgaAssetPath);
        if (videoItem == null) return;
        _lastAssetPath = svgaAssetPath;
        _lastUrl = null;
        _lastFile = null;
      } else if (fileCacheSvga != null &&
          await fileCacheSvga.exists() &&
          fileCacheSvga.path != _lastFile?.path) {
        videoItem = await SvgaMovieCache.instance.loadFromFile(fileCacheSvga);
        if (videoItem == null) return;
        _lastFile = fileCacheSvga;
        _lastAssetPath = null;
        _lastUrl = null;
      } else if (url != null && url != _lastUrl) {
        videoItem = await SvgaMovieCache.instance.loadFromUrl(url);
        if (videoItem == null) return;
        _lastUrl = url;
        _lastAssetPath = null;
        _lastFile = null;
      } else {
        return;
      }

      if (!mounted) return;

      _playAnimation(videoItem, isNeedToRepeat);
      _hiddenSomeKeys();
    } catch (e) {
      if (kDebugMode) log("SVGA load error: $e");
    }
  }

  void _hiddenSomeKeys() {
    if (ListLayout.isGrid) {
      animationController.videoItem?.dynamicItem
          .setHidden(true, "img_2103121722");
      animationController.videoItem?.dynamicItem.setHidden(true, "img_19");
      animationController.videoItem?.dynamicItem.setHidden(true, "img_17");
      animationController.videoItem?.dynamicItem.setHidden(true, "img_15");
      animationController.videoItem?.dynamicItem.setHidden(true, "img_69");
      animationController.videoItem?.dynamicItem.setHidden(true, "img_27");
      animationController.videoItem?.dynamicItem.setHidden(true, "img_29");
      animationController.videoItem?.dynamicItem.setHidden(true, "img_35");
      animationController.videoItem?.dynamicItem.setHidden(true, "img_37");
      // animationController.videoItem?.dynamicItem.setHidden(true, "img_41");
      // animationController.videoItem?.dynamicItem.setHidden(true, "img_43");
      animationController.videoItem?.dynamicItem.setHidden(true, "img_75");
      animationController.videoItem?.dynamicItem.setHidden(true, "img_79");
    }
  }

  void _playAnimation(MovieEntity videoItem, bool? isNeedToRepeat) {
    _soundSpent = false;
    animationController.muted = widget.muted;
    animationController.videoItem = videoItem;

    if (!widget.isPlaying) {
      animationController.stop();
      return;
    }

    if (isNeedToRepeat == false) {
      animationController.forward().whenComplete(() {
        animationController.stop();
      });
    } else if (_gateEnabled) {
      // Start (or stay paused) according to current visibility + lifecycle.
      _isRepeating = false;
      _applyGate();
    } else {
      _loop();
    }
  }

  /// Repeats the clip. With [soundOnce] the first pass runs alone and the audio
  /// is muted when it completes (a pause before the end keeps the sound).
  void _loop() {
    final controller = animationController;
    if (!widget.soundOnce || widget.muted || _soundSpent) {
      controller.repeat();
      return;
    }
    controller.forward(from: controller.value >= 1 ? 0 : controller.value).whenComplete(() {
      if (!mounted || controller.value < 1) return;
      _soundSpent = true;
      controller.muted = true;
      controller.repeat();
    });
  }
}

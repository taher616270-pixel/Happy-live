import 'dart:io';

import 'package:flutter/scheduler.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/url_extension.dart';

/// Full-screen viewer for one picture or a swipeable set: dark backdrop, no bars or buttons, pinch to
/// zoom, closes by a tap on the empty area or a swipe down (when not zoomed). With more than one
/// picture, dots at the bottom show which one is open. Open it with [AppImageViewer.show].
///
/// [heroTag], when given, must be the tag of the small picture it grows from (it is put on the first
/// opened picture only).
class AppImageViewer extends StatefulWidget {
  const AppImageViewer({
    super.key,
    required this.urls,
    this.initialIndex = 0,
    this.heroTag,
  });

  /// Full image URLs, in swipe order.
  final List<String> urls;
  final int initialIndex;
  final Object? heroTag;

  /// Opens one [url], or the [urls] set starting at [initialIndex].
  static Future<void> show(
    BuildContext context, {
    String? url,
    List<String>? urls,
    int initialIndex = 0,
    Object? heroTag,
  }) {
    final given = urls ?? <String>[if (url != null) url];
    final all = <String>[
      for (final u in given)
        if (u.isNotEmpty) u,
    ];
    // [initialIndex] counts in the list that was given: the empty ones before it are dropped, so it moves up by as many.
    final opened =
        given
            .take(initialIndex.clamp(0, given.length))
            .where((u) => u.isNotEmpty)
            .length;
    if (all.isEmpty) return Future.value();
    return Navigator.of(context, rootNavigator: true).push(
      PageRouteBuilder<void>(
        opaque: false,
        barrierDismissible: true,
        barrierColor: AppRole.shadow(0.92),
        transitionDuration: const Duration(milliseconds: 200),
        reverseTransitionDuration: const Duration(milliseconds: 150),
        pageBuilder:
            (_, __, ___) => AppImageViewer(
              urls: all,
              initialIndex: opened.clamp(0, all.length - 1),
              heroTag: heroTag,
            ),
        transitionsBuilder:
            (_, animation, __, child) =>
                FadeTransition(opacity: animation, child: child),
      ),
    );
  }

  @override
  State<AppImageViewer> createState() => _AppImageViewerState();
}

class _AppImageViewerState extends State<AppImageViewer> {
  late final PageController _pages = PageController(
    initialPage: widget.initialIndex,
  );
  late int _index = widget.initialIndex;
  bool _zoomed = false;

  @override
  void dispose() {
    _pages.dispose();
    super.dispose();
  }

  void _close() => Navigator.of(context).maybePop();

  @override
  Widget build(BuildContext context) {
    final many = widget.urls.length > 1;
    return Scaffold(
      backgroundColor: ColorManager.transparent,
      body: Stack(
        fit: StackFit.expand,
        children: [
          PageView.builder(
            controller: _pages,
            itemCount: widget.urls.length,
            physics: _zoomed ? const NeverScrollableScrollPhysics() : null,
            onPageChanged: (i) => setState(() => _index = i),
            itemBuilder:
                (_, i) => _ViewerPage(
                  url: widget.urls[i],
                  heroTag: i == widget.initialIndex ? widget.heroTag : null,
                  onZoomChanged: (z) {
                    if (z != _zoomed) setState(() => _zoomed = z);
                  },
                  onTapOutside: _close,
                  onSwipeDown: _close,
                ),
          ),
          if (many)
            PositionedDirectional(
              bottom: MediaQuery.paddingOf(context).bottom + AppSpace.lg.h,
              start: 0,
              end: 0,
              child: IgnorePointer(
                child: Row(
                  key: const ValueKey('app_image_viewer_dots'),
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    for (var i = 0; i < widget.urls.length; i++)
                      Container(
                        width: 6.w,
                        height: 6.h,
                        margin: EdgeInsets.symmetric(horizontal: 3.w),
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: AppRole.onDark.withValues(
                            alpha: i == _index ? 1 : 0.4,
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _ViewerPage extends StatefulWidget {
  const _ViewerPage({
    required this.url,
    required this.onZoomChanged,
    required this.onSwipeDown,
    required this.onTapOutside,
    this.heroTag,
  });

  final String url;
  final Object? heroTag;
  final ValueChanged<bool> onZoomChanged;
  final VoidCallback onSwipeDown;
  final VoidCallback onTapOutside;

  @override
  State<_ViewerPage> createState() => _ViewerPageState();
}

class _ViewerPageState extends State<_ViewerPage> {
  static const double _zoomedAbove = 1.05;
  static const double _pictureHeightShare = 0.8;

  final _controller = TransformationController();

  late final bool _onPhone = !widget.url.startsWith('http') && File(widget.url).isAbsolute && File(widget.url).existsSync();

  /// The picture's own pixel size, known once it is decoded (null while it loads).
  Size? _natural;

  bool get _drawnByOwnRenderer =>
      assetUrlExtension(widget.url) == 'svg' ||
      animatedRendererForUrl(widget.url) != null;

  bool get _isZoomed => _controller.value.getMaxScaleOnAxis() > _zoomedAbove;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _onEnd(ScaleEndDetails details) {
    widget.onZoomChanged(_isZoomed);
    if (!_isZoomed && details.velocity.pixelsPerSecond.dy > 600) {
      widget.onSwipeDown();
    }
  }

  void _onSize(Size size) {
    if (!mounted || _natural == size) return;
    // A picture already in the image cache reports while the tree is being built.
    if (SchedulerBinding.instance.schedulerPhase ==
        SchedulerPhase.persistentCallbacks) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _onSize(size));
      return;
    }
    setState(() => _natural = size);
  }

  /// True when [tap] (in the page's coordinates) lands on the picture as drawn now: contain-fitted in the
  /// box the viewer gives it, then moved and zoomed by the current transformation.
  bool _onPicture(Offset tap, Size page) {
    final box = Size(page.width, page.height * _pictureHeightShare);
    final inBox =
        tap -
        Offset((page.width - box.width) / 2, (page.height - box.height) / 2);
    final scene = _controller.toScene(inBox);
    final natural = _natural;
    if (natural == null || natural.isEmpty) {
      // Nothing decoded yet. A picture still loading (or failed) shows nothing to protect, so the tap closes. An svg or an animated
      // asset is drawn by its own renderer and has no decodable pixel size: its whole box counts as the picture.
      return _drawnByOwnRenderer && (Offset.zero & box).contains(scene);
    }
    final fit = applyBoxFit(BoxFit.contain, natural, box).destination;
    final drawn = Alignment.center.inscribe(fit, Offset.zero & box);
    return drawn.contains(scene);
  }

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final page = constraints.biggest;
        // wrapsChild: the loaded file reaches fileBuilder, which draws it and reports its pixel size; while it loads
        // (or failed) nothing is drawn and no size is known.
        // A path of a file on this phone (a picture that was downloaded or is still being sent) opens from the file, never from the network.
        Widget picture = _onPhone
            ? _SizedPicture(
                provider: FileImage(File(widget.url)),
                width: page.width,
                height: page.height * _pictureHeightShare,
                onSize: _onSize,
              )
            : ImageViewWidget(
                url: widget.url,
                boxFit: BoxFit.contain,
                width: page.width,
                height: page.height * _pictureHeightShare,
                wrapsChild: !_drawnByOwnRenderer,
                fileBuilder:
                    (path, _) => _SizedPicture(
                      provider: FileImage(File(path)),
                      width: page.width,
                      height: page.height * _pictureHeightShare,
                      onSize: _onSize,
                    ),
              );
        if (widget.heroTag != null) {
          picture = Hero(tag: widget.heroTag!, child: picture);
        }
        // The page is opaque: a tap anywhere but on the drawn picture closes (the black bands of a wide cover included).
        return GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTapUp: (details) {
            if (!_onPicture(details.localPosition, page)) widget.onTapOutside();
          },
          child: Center(
            child: InteractiveViewer(
              transformationController: _controller,
              minScale: 1,
              maxScale: 5,
              onInteractionEnd: _onEnd,
              child: picture,
            ),
          ),
        );
      },
    );
  }
}

/// A contain-fitted picture that tells its owner the pixel size of the image once it is decoded.
class _SizedPicture extends StatefulWidget {
  const _SizedPicture({
    required this.provider,
    required this.width,
    required this.height,
    required this.onSize,
  });

  final ImageProvider provider;
  final double width;
  final double height;
  final ValueChanged<Size> onSize;

  @override
  State<_SizedPicture> createState() => _SizedPictureState();
}

class _SizedPictureState extends State<_SizedPicture> {
  ImageStream? _stream;
  late final ImageStreamListener _listener = ImageStreamListener((info, _) {
    widget.onSize(
      Size(info.image.width.toDouble(), info.image.height.toDouble()),
    );
  });

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final next = widget.provider.resolve(
      createLocalImageConfiguration(context),
    );
    if (next.key == _stream?.key) return;
    _stream?.removeListener(_listener);
    _stream = next..addListener(_listener);
  }

  @override
  void dispose() {
    _stream?.removeListener(_listener);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Image(
    image: widget.provider,
    fit: BoxFit.contain,
    width: widget.width,
    height: widget.height,
  );
}

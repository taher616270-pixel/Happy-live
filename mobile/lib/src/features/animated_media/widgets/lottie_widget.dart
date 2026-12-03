import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:lottie/lottie.dart';

/// A Lottie animation read from an address ([url]) or from a file inside the app ([assetPath]: the file a theme brings). A file that cannot be loaded
/// draws nothing and calls [detectError].
///
/// The animation runs on this widget's own ticker, so it stops by itself while the page is not shown (a tab, a route under another: [TickerMode]); with
/// [pauseInBackground] it also holds while the app is in the background and goes on when it is back.
class CacheLottieWidget extends StatefulWidget {
  const CacheLottieWidget({
    super.key,
    this.url,
    this.assetPath,
    this.width,
    this.height,
    this.fit,
    this.loop = true,
    this.pauseInBackground = false,
    this.detectError,
    this.bundle,
  }) : assert(url != null || assetPath != null, 'a Lottie needs an address or a file of the app');

  final String? url;
  final String? assetPath;
  final double? width;
  final double? height;
  final BoxFit? fit;
  final bool loop;
  final bool pauseInBackground;
  final VoidCallback? detectError;

  /// Tests hand the bundle the file is read from.
  @visibleForTesting
  final AssetBundle? bundle;

  @override
  State<CacheLottieWidget> createState() => CacheLottieWidgetState();
}

class CacheLottieWidgetState extends State<CacheLottieWidget> with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(vsync: this);
  bool _loaded = false;

  /// The controller that drives the picture (tests read its state).
  @visibleForTesting
  AnimationController get controller => _controller;

  bool get _mayPlay => !widget.pauseInBackground || AppLifecycleSignal.isForeground.value;

  @override
  void initState() {
    super.initState();
    AppLifecycleSignal.isForeground.addListener(_sync);
  }

  @override
  void didUpdateWidget(CacheLottieWidget oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.pauseInBackground != widget.pauseInBackground || oldWidget.loop != widget.loop) _sync();
  }

  void _sync() {
    if (!_loaded) return;
    if (_mayPlay) {
      if (!_controller.isAnimating) widget.loop ? _controller.repeat() : _controller.forward();
    } else {
      _controller.stop();
    }
  }

  void _onLoaded(LottieComposition composition) {
    _controller.duration = composition.duration;
    _loaded = true;
    _sync();
  }

  @override
  void dispose() {
    AppLifecycleSignal.isForeground.removeListener(_sync);
    _controller.dispose();
    super.dispose();
  }

  Widget _failed(BuildContext context, Object error, StackTrace? stack) {
    widget.detectError?.call();
    return SizedBox(width: widget.width, height: widget.height);
  }

  @override
  Widget build(BuildContext context) {
    final asset = widget.assetPath;
    if (asset != null) {
      return Lottie.asset(
        asset,
        bundle: widget.bundle,
        controller: _controller,
        onLoaded: _onLoaded,
        width: widget.width,
        height: widget.height,
        fit: widget.fit,
        errorBuilder: _failed,
      );
    }
    return Lottie.network(
      EndPoints.getImage(widget.url!),
      controller: _controller,
      onLoaded: _onLoaded,
      width: widget.width,
      height: widget.height,
      fit: widget.fit,
      errorBuilder: _failed,
    );
  }
}

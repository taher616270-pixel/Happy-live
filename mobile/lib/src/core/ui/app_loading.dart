import 'dart:io';

import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/index.dart';

/// The one loading state. A spinner in the accent colour, or the animation the
/// panel picked (`loading_animation_url`). [AppLoading.inline] is the footer of a paginated list,
/// [AppLoading.panel] fills a fixed 320 dp block. [color] pins the spinner
/// (screens that never follow the theme).
class AppLoading extends StatelessWidget {
  const AppLoading({super.key, this.color, this.size})
    : inline = false,
      panel = false;

  const AppLoading.inline({super.key, this.color, this.size})
    : inline = true,
      panel = false;

  const AppLoading.panel({super.key, this.color, this.size})
    : inline = false,
      panel = true;

  final Color? color;
  final double? size;
  final bool inline;
  final bool panel;

  @override
  Widget build(BuildContext context) {
    final Widget spinner = _Spinner(color: color, size: size);
    if (inline) {
      return Padding(
        padding: EdgeInsets.symmetric(vertical: AppSpace.lg.h),
        child: Center(child: spinner),
      );
    }
    return panel
        ? SizedBox(height: 320.h, child: Center(child: spinner))
        : Center(child: spinner);
  }
}

class _Spinner extends StatelessWidget {
  const _Spinner({this.color, this.size});

  final Color? color;
  final double? size;

  @override
  Widget build(BuildContext context) {
    final side = size?.h ?? 30.h;
    final spinner = SizedBox(
      width: side,
      height: side,
      child: CircularProgressIndicator(
        strokeWidth: 2.5,
        valueColor: AlwaysStoppedAnimation<Color>(color ?? AppRole.accentEdge),
      ),
    );
    final uri = Uri.tryParse(ConstantsManager.loadingAnimationUrl);
    if (uri == null || !(uri.scheme == 'https' || uri.scheme == 'http')) {
      return spinner;
    }
    final request = AnimatedAssetRequest(url: uri.toString(), width: side * 2, height: side * 2);
    // An animation an installed player claims is drawn by it; anything else is a
    // still picture, and a picture that cannot load leaves the spinner.
    final player = animatedRendererForRequest(request);
    return SizedBox(
      width: side * 2,
      height: side * 2,
      child: player != null
          ? Builder(builder: (context) => player.build(context, request))
          : _LoadingPicture(url: uri.toString(), spinner: spinner),
    );
  }
}

/// The panel's still loading picture, kept on the phone: the first look downloads it, every later one paints from the file in its
/// first frame. The spinner shows while it comes and when it cannot be had.
class _LoadingPicture extends StatefulWidget {
  const _LoadingPicture({required this.url, required this.spinner});

  final String url;
  final Widget spinner;

  @override
  State<_LoadingPicture> createState() => _LoadingPictureState();
}

class _LoadingPictureState extends State<_LoadingPicture> {
  File? _file;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void didUpdateWidget(_LoadingPicture old) {
    super.didUpdateWidget(old);
    if (old.url != widget.url) {
      _file = null;
      _load();
    }
  }

  void _load() {
    final url = widget.url;
    final cache = AssetCacheManager();
    _file = cache.cachedFileSync(url);
    if (_file != null) return;
    cache.getCachedAsset(url).then((file) {
      if (mounted && widget.url == url && file != null) setState(() => _file = file);
    }, onError: (_) {});
  }

  @override
  Widget build(BuildContext context) {
    final file = _file;
    if (file == null) return widget.spinner;
    return Image.file(file, errorBuilder: (_, __, ___) => widget.spinner);
  }
}

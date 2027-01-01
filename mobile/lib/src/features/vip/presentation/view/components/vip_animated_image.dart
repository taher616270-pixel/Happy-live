import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/index.dart';

/// A VIP picture that may be an animation. The animation player (the feature that owns the animated kinds) fills
/// [animatedAssetRenderers]; the kind names below are the ones it answers to. With nobody filling them the
/// animated kinds draw an empty box, a still picture always draws.
class VipAnimatedImage extends StatelessWidget {
  const VipAnimatedImage({
    super.key,
    required this.url,
    this.type = '',
    this.width,
    this.height,
    this.fit,
    this.heightLoading,
    this.widthLoading,
  });

  final String url;

  /// The `*_type` the server sent next to the file (`svga`, `vap`, `alpha`, `image`...), '' when it sent none.
  final String type;
  final double? width;
  final double? height;
  final BoxFit? fit;

  /// Size of the shimmer drawn while a still picture loads.
  final double? heightLoading;
  final double? widthLoading;

  static bool _isSvga(String url) {
    final lower = url.toLowerCase();
    return lower.contains('.svga') || lower.contains('.zz') || lower.contains('.zzz');
  }

  @override
  Widget build(BuildContext context) {
    final String? kind = _isSvga(url)
        ? 'svga'
        : switch (type) {
            'vap' => 'vap',
            'alpha' => 'alpha',
            _ => null,
          };
    if (kind == null) {
      return ImageViewWidget(url: url, width: width, height: height, boxFit: fit ?? BoxFit.contain, heightLoading: heightLoading, widthLoading: widthLoading, centerShimmer: heightLoading != null);
    }
    return AnimatedAsset(
      kind: kind,
      request: AnimatedAssetRequest(url: url, width: width, height: height, fit: fit),
    );
  }
}

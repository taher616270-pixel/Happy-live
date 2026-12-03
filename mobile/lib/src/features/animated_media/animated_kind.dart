/// The names of the renderers the animation_player component registers with
/// [AnimatedAsset]; the base owns the list so it can map an [AssetKind] to one.
abstract final class AnimatedKind {
  const AnimatedKind._();

  /// A `.svga` clip fetched through the cache (`CacheSvgaWidget`).
  static const String svga = 'svga';

  /// A `.svga` clip played from an asset, a file or a url with transport
  /// controls (`ShowSVGA`).
  static const String svgaPlayer = 'svga.player';
  static const String pag = 'pag';
  static const String vap = 'vap';
  static const String alpha = 'alpha';

  /// A plain `.mp4` clip (`CacheVideoWidget`).
  static const String mp4 = 'mp4';

  /// A Lottie `.json` animation.
  static const String lottie = 'lottie';
}

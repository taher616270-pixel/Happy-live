import 'package:general/src/core/index.dart';

/// The icon of a feature's entry (a tab, a menu row, a header button) in the one way the whole app draws them, so the admin can swap any of them from the panel.
///
/// The picture that ships with the app ([fallbackAsset], or [fallback] for what is not a plain picture, a theme's own glyph) is drawn first and stays under the
/// panel's upload ([RemoteIcons.urlFor] of [iconKey]) while the upload loads, so nothing blinks and no box is empty. Once the upload is on screen the bundled
/// one is taken away (it keeps its space, so the size does not move): a picture with transparent parts (most webp and png) must not show the old icon through it.
///
/// Order: the panel's upload, then [legacyUrl] (the link an older server sent for the same place), then the theme's replacement ([fallback]), then the bundled
/// [fallbackAsset]. A [legacyUrl] is drawn the same way as an upload.
///
/// [tint] is for a one-colour icon (an svg or a mono picture): it is drawn in [color] ([AppRole.textPrimary] when none). A full-colour icon ([tint] false,
/// the default) is never recoloured, whatever [color] says.
class AppFeatureIcon extends StatelessWidget {
  const AppFeatureIcon({
    super.key,
    this.iconKey,
    this.fallbackAsset,
    this.fallback,
    this.legacyUrl,
    this.tint = false,
    this.color,
    this.size,
    this.fit = BoxFit.contain,
    this.semanticLabel,
  }) : assert(fallbackAsset != null || fallback != null, 'AppFeatureIcon needs the bundled picture to draw under the upload');

  /// The key the panel lists this icon under; null for a place the panel cannot swap (only [legacyUrl] can replace the bundled picture there).
  final String? iconKey;
  final String? fallbackAsset;

  /// What a theme draws in place of [fallbackAsset]; wins over it, never over an upload.
  final WidgetBuilder? fallback;
  final String? legacyUrl;
  final bool tint;
  final Color? color;
  final double? size;
  final BoxFit fit;
  final String? semanticLabel;

  /// Tests draw the uploaded picture without a network: given the link, the size, the fit and the call that tells the icon the picture is on screen.
  @visibleForTesting
  static Widget Function(String url, double? size, BoxFit fit, VoidCallback onLoaded)? uploadBuilder;

  @visibleForTesting
  static bool isSvgLink(String url) {
    final q = url.indexOf('?');
    return (q < 0 ? url : url.substring(0, q)).toLowerCase().endsWith('.svg');
  }

  Color? get _ink => tint ? (color ?? AppRole.textPrimary) : null;

  Widget _tinted(Widget picture) => _ink == null ? picture : ColorFiltered(colorFilter: ColorFilter.mode(_ink!, BlendMode.srcIn), child: picture);

  Widget _under(BuildContext context) {
    if (fallback != null) return fallback!(context);
    return _tinted(
      Image.asset(
        fallbackAsset!,
        width: size,
        height: size,
        fit: fit,
        errorBuilder: (_, __, ___) => SizedBox(width: size, height: size),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<Map<String, String>>(
      valueListenable: RemoteIcons.links,
      builder: (context, _, __) {
        final uploaded = iconKey == null ? '' : RemoteIcons.urlFor(iconKey!);
        final url = uploaded.isNotEmpty ? uploaded : (legacyUrl ?? '');
        final Widget icon = url.isEmpty
            ? _under(context)
            : _OverBundled(
                key: ValueKey(url),
                bundled: _under(context),
                upload: (onLoaded) => KeyedSubtree(key: const ValueKey('app_feature_icon_upload'), child: _tinted(_picture(url, onLoaded))),
              );
        final Widget sized = size == null ? icon : SizedBox(width: size, height: size, child: icon);
        return semanticLabel == null ? ExcludeSemantics(child: sized) : Semantics(label: semanticLabel, image: true, child: sized);
      },
    );
  }

  Widget _picture(String url, VoidCallback onLoaded) {
    final custom = uploadBuilder;
    if (custom != null) return custom(url, size, fit, onLoaded);
    return isSvgLink(url)
        ? CacheSvgWidget(url: url, width: size, height: size, boxFit: fit, hideStates: true, skipLoadingPlaceholder: true, isStopLoadingAndError: true, onLoaded: onLoaded)
        : CacheImageWidget(url: url, width: size, height: size, boxFit: fit, hideStates: true, skipLoadingPlaceholder: true, isStopLoadingAndError: true, onLoaded: onLoaded);
  }
}

/// The bundled picture under an upload until the upload is on screen, then only the upload (the bundled one is kept in the tree, not painted, so the size holds).
class _OverBundled extends StatefulWidget {
  const _OverBundled({super.key, required this.bundled, required this.upload});

  final Widget bundled;
  final Widget Function(VoidCallback onLoaded) upload;

  @override
  State<_OverBundled> createState() => _OverBundledState();
}

class _OverBundledState extends State<_OverBundled> {
  bool _loaded = false;

  void _onLoaded() {
    if (!_loaded && mounted) setState(() => _loaded = true);
  }

  @override
  Widget build(BuildContext context) {
    return Stack(
      alignment: Alignment.center,
      fit: StackFit.passthrough,
      children: [
        Visibility(visible: !_loaded, maintainSize: true, maintainAnimation: true, maintainState: true, child: widget.bundled),
        Positioned.fill(child: widget.upload(_onLoaded)),
      ],
    );
  }
}

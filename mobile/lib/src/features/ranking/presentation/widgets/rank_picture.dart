import 'package:general/src/core/index.dart';

/// A picture of the ranking page the panel can swap ([iconKey]): the bundled [asset] drawn exactly as the page always drew it (its own [fit] and
/// [filterQuality]) until the panel has uploaded one for the key, and then the upload over it ([AppFeatureIcon], which keeps the bundled one under the
/// upload until it is on screen). A key with no upload (or none at all) never touches the icon layer, so the page's pixels do not change.
class RankPicture extends StatelessWidget {
  final String? iconKey;
  final String asset;
  final BoxFit fit;
  final FilterQuality filterQuality;

  const RankPicture({super.key, required this.iconKey, required this.asset, required this.fit, required this.filterQuality});

  static bool _isVideoLink(String url) {
    final q = url.indexOf('?');
    return (q < 0 ? url : url.substring(0, q)).toLowerCase().endsWith('.mp4');
  }

  @override
  Widget build(BuildContext context) {
    final bundled = Image.asset(asset, fit: fit, filterQuality: filterQuality);
    final key = iconKey;
    if (key == null) return bundled;
    return ValueListenableBuilder<Map<String, String>>(
      valueListenable: RemoteIcons.links,
      // a link the panel kept that is a video (an old upload, the ranking takes pictures only) is not a picture: the bundled stage stays
      builder: (context, _, __) => RemoteIcons.urlFor(key).isEmpty || _isVideoLink(RemoteIcons.urlFor(key))
          ? bundled
          : AppFeatureIcon(iconKey: key, fallback: (_) => bundled, fit: fit),
    );
  }
}

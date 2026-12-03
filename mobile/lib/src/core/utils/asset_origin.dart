import 'package:general/src/core/constants/end_points.dart';

/// Where a product animation (animation or media file) may be
/// fetched from: only our own storage or API host. A link naming any other
/// host is never downloaded or played: the asset
/// URLs come from the server, but a hostile user must not be
/// able to make other phones load a file from their server.
class AssetOrigin {
  AssetOrigin._();

  static Set<String> get _hosts => {
        for (final base in [EndPoints.storageURL, EndPoints.domainURL])
          if (base.isNotEmpty) Uri.tryParse(base)?.host.toLowerCase() ?? '',
      }..remove('');

  /// True when [absoluteUrl] is http(s) on the storage or API host.
  static bool isTrusted(String? absoluteUrl) {
    if (absoluteUrl == null || absoluteUrl.isEmpty) return false;
    final uri = Uri.tryParse(absoluteUrl);
    if (uri == null || !(uri.scheme == 'https' || uri.scheme == 'http')) {
      return false;
    }
    return _hosts.contains(uri.host.toLowerCase());
  }
}

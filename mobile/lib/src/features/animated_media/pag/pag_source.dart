import 'dart:typed_data';

import 'package:general/src/features/animated_media/asset_kind.dart';

/// Where a `.pag` animation comes from. A PAG file starts with the ASCII bytes
/// `PAG`; anything else is refused up front instead of being handed to the
/// native decoder (which answers a bad file with a blank texture and no error).
sealed class PagSource {
  const PagSource();

  /// Picks exactly one source. [bytes] wins over [asset], which wins over
  /// [url] (https only, a plain http link is refused). Returns null when
  /// nothing usable was given or the bytes are not a
  /// PAG file.
  static PagSource? resolve({Uint8List? bytes, String? asset, String? url}) {
    if (bytes != null && bytes.isNotEmpty) {
      return isPagFile(bytes) ? PagBytesSource(bytes) : null;
    }
    if (asset != null && asset.trim().isNotEmpty) {
      return PagAssetSource(asset.trim());
    }
    if (url != null && url.trim().isNotEmpty) {
      final uri = Uri.tryParse(url.trim());
      if (uri != null && uri.scheme == 'https' && uri.host.isNotEmpty) {
        return PagNetworkSource(uri.toString());
      }
    }
    return null;
  }

  static bool isPagFile(Uint8List head) => isPagHeader(head);
}

class PagBytesSource extends PagSource {
  const PagBytesSource(this.bytes);
  final Uint8List bytes;
}

class PagAssetSource extends PagSource {
  const PagAssetSource(this.name, {this.package});
  final String name;
  final String? package;
}

class PagNetworkSource extends PagSource {
  const PagNetworkSource(this.url);
  final String url;
}

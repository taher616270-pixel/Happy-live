import 'dart:io';

import 'package:general/src/core/cache/image_cache_manager.dart';

typedef VoiceCachedLookup = File? Function(String url);
typedef VoiceFetch = Future<File?> Function(String url);

class VoicePlaybackSource {
  VoicePlaybackSource({VoiceCachedLookup? cached, VoiceFetch? fetch})
      : _cached = cached ?? ((url) => AssetCacheManager().cachedFileSync(url)),
        _fetch = fetch ?? ((url) => AssetCacheManager().getCachedAsset(url));

  static final VoicePlaybackSource instance = VoicePlaybackSource();

  final VoiceCachedLookup _cached;
  final VoiceFetch _fetch;

  Future<String?> resolve(String url, [void Function(double? progress)? onProgress]) async {
    final hit = _cached(url);
    if (hit != null) return hit.path;
    return (await _fetch(url))?.path;
  }

  void warm(String url) {
    if (_cached(url) != null) return;
    _fetch(url).then((_) {}, onError: (_) {});
  }
}

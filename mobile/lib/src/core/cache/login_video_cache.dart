import 'package:general/src/core/cache/asset_cache_base.dart';

/// Disk cache for the login screen's background video.
///
/// Lives in core on purpose: the login screen is base, and the base may not
/// reach into a component. Only our own storage / API host is ever fetched.
class LoginVideoCache extends AssetCacheBase {
  static final LoginVideoCache _instance = LoginVideoCache._internal();
  factory LoginVideoCache() => _instance;
  LoginVideoCache._internal() {
    initAsync();
  }

  @override
  String get boxName => 'login_video_box';

  @override
  int get maxCacheBytes => 12 * 1024 * 1024;

  @override
  String get logTag => '[LoginVideoCache]';

  @override
  bool get onlyOurOrigin => true;

  /// True when [url] is an absolute link on our own storage / API host.
  bool isTrusted(String url) => resolveUrl(url) == url;
}

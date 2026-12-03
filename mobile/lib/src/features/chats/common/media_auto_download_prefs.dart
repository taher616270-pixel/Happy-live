import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';

enum MediaNetworkPolicy { always, wifiOnly, mobileOnly }

/// What a message carries to be downloaded. A voice note is not here: it always downloads by itself.
enum ChatMediaKind { photo, video }

class MediaAutoDownloadPrefs {
  MediaAutoDownloadPrefs._();

  static const String _kPhotos = 'media_auto_download_photos';
  static const String _kVideos = 'media_auto_download_videos';
  static const String _kPolicy = 'media_auto_download_policy';

  /// As in WhatsApp: photos download by themselves until switched off, videos only once switched on.
  static bool isAutoDownloadEnabled(ChatMediaKind kind) {
    return HiveManager().getData<bool>(KeysManager.USER_BOX, _key(kind)) ?? (kind == ChatMediaKind.photo);
  }

  static Future<void> setAutoDownloadEnabled(ChatMediaKind kind, bool value) {
    return HiveManager().saveData(KeysManager.USER_BOX, _key(kind), value);
  }

  static String _key(ChatMediaKind kind) => kind == ChatMediaKind.photo ? _kPhotos : _kVideos;

  static MediaNetworkPolicy networkPolicy() {
    final raw =
        HiveManager().getData<String>(KeysManager.USER_BOX, _kPolicy) ?? 'always';
    switch (raw) {
      case 'wifi':
        return MediaNetworkPolicy.wifiOnly;
      case 'mobile':
        return MediaNetworkPolicy.mobileOnly;
      default:
        return MediaNetworkPolicy.always;
    }
  }

  static Future<void> setNetworkPolicy(MediaNetworkPolicy policy) {
    final raw = switch (policy) {
      MediaNetworkPolicy.wifiOnly => 'wifi',
      MediaNetworkPolicy.mobileOnly => 'mobile',
      MediaNetworkPolicy.always => 'always',
    };
    return HiveManager().saveData(KeysManager.USER_BOX, _kPolicy, raw);
  }

  static Future<bool> shouldAutoDownload(ChatMediaKind kind) async {
    if (!isAutoDownloadEnabled(kind)) return false;
    final policy = networkPolicy();
    if (policy == MediaNetworkPolicy.always) return true;

    final results = await Connectivity().checkConnectivity();
    final onWifi = results.contains(ConnectivityResult.wifi);
    final onMobile = results.contains(ConnectivityResult.mobile);
    if (policy == MediaNetworkPolicy.wifiOnly) return onWifi;
    if (policy == MediaNetworkPolicy.mobileOnly) return onMobile;
    return true;
  }
}

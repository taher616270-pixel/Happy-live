import 'dart:io';

import 'package:general/src/core/cache/login_video_cache.dart';
import 'package:general/src/core/index.dart';

/// The login screen's background video: one mp4 the panel uploads,
/// delivered by app-check as `login_background_video` (a full URL, or null)
/// and `login_background_video_version`.
///
/// Downloaded once and kept on disk; downloaded again only when the URL or the
/// version changed. A null / empty value forgets the file at once, so going
/// back to "no video" in the panel needs no reinstall. A link that is not on
/// our own asset host is never downloaded. [sync] never throws: the login
/// screen keeps its own background whenever anything here fails.
abstract final class LoginVideoStore {
  /// Replaced in tests: downloads [url] and returns the local file.
  static Future<File?> Function(String url) fetch =
      (url) => LoginVideoCache().getCachedAsset(url);

  /// Replaced in tests: drops the cached copy of [url], so the next [fetch] downloads.
  static Future<void> Function(String url) evict =
      (url) => LoginVideoCache().evict(url);

  /// The panel caps the upload at 10 MB; a bigger file is not played.
  static const int maxBytes = 10 * 1024 * 1024;

  /// The local file to play now; null = no video (the screen keeps its own
  /// background). Updated by [sync] when a download lands or the video is
  /// removed in the panel.
  static final ValueNotifier<String?> current = ValueNotifier<String?>(null);

  /// The stored file if it is still on disk, else null.
  static String? pathFor() {
    final path = HiveManager().getData<String>(
      KeysManager.USER_BOX,
      KeysManager.LOGIN_VIDEO_KEY,
    );
    if (path != null && path.isNotEmpty && File(path).existsSync()) return path;
    return null;
  }

  /// Reads what a previous launch stored, so the first frame already has it.
  static void restore() {
    current.value = pathFor();
  }

  static Future<void> sync(String? rawUrl, int? version) async {
    try {
      await _sync(rawUrl, version);
    } catch (e) {
      Methods.printLog(
        '[LoginVideo] sync failed, keeping the current background: $e',
      );
    }
  }

  static Future<void> _sync(String? rawUrl, int? version) async {
    final hive = HiveManager();
    final url = rawUrl?.trim() ?? '';

    if (url.isEmpty) {
      await _clear();
      return;
    }
    if (!LoginVideoCache().isTrusted(url)) {
      Methods.printLog('[LoginVideo] untrusted host, not downloaded');
      await _clear();
      return;
    }

    final storedUrl = hive.getData<String>(
      KeysManager.USER_BOX,
      KeysManager.LOGIN_VIDEO_URL_KEY,
    );
    final storedVersion = hive.getData<int>(
      KeysManager.USER_BOX,
      KeysManager.LOGIN_VIDEO_VERSION_KEY,
    );
    final onDisk = pathFor();
    // No version from the server (older panel) => the url alone decides.
    final sameVersion = version == null || storedVersion == version;
    if (storedUrl == url && sameVersion && onDisk != null) {
      current.value = onDisk;
      return;
    }

    // The cache answers a known path without downloading: a replaced file on the
    // same url (new version) must drop its cached copy first, or the old video stays.
    if (storedUrl == url) await evict(url);

    final file = await fetch(url);
    if (file == null || !file.existsSync()) return;
    if (file.lengthSync() > maxBytes) {
      Methods.printLog('[LoginVideo] file over 10 MB, not played');
      await evict(url);
      return;
    }

    final previous = hive.getData<String>(
      KeysManager.USER_BOX,
      KeysManager.LOGIN_VIDEO_KEY,
    );
    await hive.saveData(
      KeysManager.USER_BOX,
      KeysManager.LOGIN_VIDEO_KEY,
      file.path,
    );
    await hive.saveData(
      KeysManager.USER_BOX,
      KeysManager.LOGIN_VIDEO_URL_KEY,
      url,
    );
    if (version != null) {
      await hive.saveData(
        KeysManager.USER_BOX,
        KeysManager.LOGIN_VIDEO_VERSION_KEY,
        version,
      );
    } else {
      await hive.deleteData(
        KeysManager.USER_BOX,
        KeysManager.LOGIN_VIDEO_VERSION_KEY,
      );
    }
    current.value = file.path;
    if (previous != null && previous != file.path) await _delete(previous);
  }

  static Future<void> _clear() async {
    final hive = HiveManager();
    final path = hive.getData<String>(
      KeysManager.USER_BOX,
      KeysManager.LOGIN_VIDEO_KEY,
    );
    await hive.deleteData(KeysManager.USER_BOX, KeysManager.LOGIN_VIDEO_KEY);
    await hive.deleteData(
      KeysManager.USER_BOX,
      KeysManager.LOGIN_VIDEO_URL_KEY,
    );
    await hive.deleteData(
      KeysManager.USER_BOX,
      KeysManager.LOGIN_VIDEO_VERSION_KEY,
    );
    current.value = null;
    if (path != null && path.isNotEmpty) await _delete(path);
  }

  static Future<void> _delete(String path) async {
    try {
      final file = File(path);
      if (file.existsSync()) await file.delete();
    } catch (e) {
      Methods.printLog('[LoginVideo] could not delete $path: $e');
    }
  }
}

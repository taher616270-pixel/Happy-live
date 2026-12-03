import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/features/wallet/wallet_assets.dart';

/// THE single user-diamond image of the app: the panel's "User Diamond Image" (Settings, Wallet tab), which the server mirrors to
/// `<storage_url>/user_diamond.png`, the same way [CoinIcon] follows the coin picture. Until the panel image resolves (first boot,
/// offline, never uploaded) the baked blue diamond shows, so the slot is never blank; once it lands every live icon flips to it.
class DiamondIcon extends StatefulWidget {
  const DiamondIcon({super.key, this.size, this.fit = BoxFit.contain});

  final double? size;
  final BoxFit fit;

  static File? _resolved;
  static bool _loading = false;
  static bool _refreshedThisSession = false;
  static final ValueNotifier<int> _rev = ValueNotifier<int>(0);

  static String get _url => '${EndPoints.storageURL}user_diamond.png';

  /// Bumped whenever the resolved panel image appears or changes (the test reads it).
  @visibleForTesting
  static ValueListenable<int> get revision => _rev;

  @visibleForTesting
  static void resetForTest() {
    _resolved = null;
    _loading = false;
    _refreshedThisSession = false;
  }

  static Future<void> _ensureLoaded() async {
    if (_loading || EndPoints.storageURL.isEmpty) return;
    if (_resolved != null && _refreshedThisSession) return;
    _loading = true;
    try {
      final cache = AssetCacheManager();
      if (_resolved == null) {
        final file = await cache.getCachedAsset(_url);
        if (file != null) {
          _resolved = file;
          _rev.value++;
        }
      }
      // the server overwrites the file in place (same key): one re-download per session picks up a new picture
      if (!_refreshedThisSession) {
        _refreshedThisSession = true;
        final fresh = await cache.downloadWithProgress(_url);
        if (fresh != null) {
          await FileImage(fresh).evict();
          _resolved = fresh;
          _rev.value++;
        }
      }
    } catch (_) {
      _refreshedThisSession = false;
    } finally {
      _loading = false;
    }
  }

  @override
  State<DiamondIcon> createState() => _DiamondIconState();
}

class _DiamondIconState extends State<DiamondIcon> {
  @override
  void initState() {
    super.initState();
    DiamondIcon._ensureLoaded();
  }

  @override
  Widget build(BuildContext context) {
    final size = widget.size;
    return ValueListenableBuilder<int>(
      valueListenable: DiamondIcon._rev,
      builder: (context, rev, _) {
        final file = DiamondIcon._resolved;
        if (file != null) {
          return Image.file(
            file,
            key: ValueKey('diamond-icon-$rev'),
            width: size,
            height: size,
            fit: widget.fit,
            gaplessPlayback: true,
            errorBuilder: (context, error, stackTrace) => _fallback(size),
          );
        }
        return _fallback(size);
      },
    );
  }

  Widget _fallback(double? size) => Image.asset(
        WalletAssets.userDiamond,
        width: size,
        height: size,
        fit: widget.fit,
        errorBuilder: (context, error, stackTrace) => SizedBox(width: size, height: size),
      );
}

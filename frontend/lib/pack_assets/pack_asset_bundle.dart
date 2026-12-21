import 'dart:convert';
import 'dart:typed_data';

import 'package:flutter/services.dart';

import 'mall_assets_data.dart';
import 'pack_assets_data.dart';
import 'packages_assets_data.dart';
import 'room_stage_assets_data.dart';

/// Serves the pack icons (voice_rooms/chat/profile/levels/mall) from bytes
/// embedded in the app, so the exact pack shape appears in every web build
/// without a copy step in CI or Cloudflare Pages. All other assets fall
/// through to the platform bundle.
class PackAssetBundle extends AssetBundle {
  static Uint8List? packBytes(String key) {
    final encoded = packAssetBase64[key] ??
        mallAssetBase64[key] ??
        packagesAssetBase64[key] ??
        roomStageAssetBase64[key];
    if (encoded == null) return null;
    return base64Decode(encoded);
  }

  @override
  Future<ByteData> load(String key) async {
    final bytes = packBytes(key);
    if (bytes != null) {
      return ByteData.view(bytes.buffer, bytes.offsetInBytes, bytes.length);
    }
    return rootBundle.load(key);
  }
}

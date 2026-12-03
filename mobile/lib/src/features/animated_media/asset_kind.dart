import 'dart:typed_data';

import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/utils/url_extension.dart';

/// What a product animation (frame, mic wave, card...) is, so the
/// one place that draws it can pick the player. The backend names it with an
/// `anim_type` / `image_type` string; the file extension and, for PAG, the
/// file header back it up.
enum AssetKind { svga, vap, alphaMp4, mp4, image, pag, lottie, unknown }

const Set<String> _imageNames = {
  'png',
  'jpg',
  'jpeg',
  'webp',
  'gif',
  'svg',
  'image',
  'img',
};

AssetKind? _byName(String name) {
  switch (name) {
    case 'svga':
    case 'zz':
    case 'zzz':
      return AssetKind.svga;
    case 'vap':
      return AssetKind.vap;
    case 'alpha':
      return AssetKind.alphaMp4;
    case 'mp4':
      return AssetKind.mp4;
    case 'pag':
      return AssetKind.pag;
    case 'lottie':
    case 'json':
      return AssetKind.lottie;
  }
  return _imageNames.contains(name) ? AssetKind.image : null;
}

/// The kind named by [animType] (the backend's `anim_type`/`image_type`); when
/// it is empty or unknown, by the extension of [url]. An unrecognised pair is
/// [AssetKind.unknown], never a guess.
AssetKind assetKindOf(String? animType, {String? url}) {
  final declared = (animType ?? '').trim().toLowerCase();
  return _byName(declared) ?? _byName(assetUrlExtension(url)) ?? AssetKind.unknown;
}

/// True when [head] (the first bytes of a file) is a PAG file: `PAG`.
bool isPagHeader(Uint8List head) =>
    head.length >= 3 && head[0] == 0x50 && head[1] == 0x41 && head[2] == 0x47;

/// The kind of a downloaded file: a PAG header wins over whatever the record
/// declared, otherwise [declared] / [url] decide.
AssetKind assetKindOfBytes(Uint8List head, {String? declared, String? url}) =>
    isPagHeader(head) ? AssetKind.pag : assetKindOf(declared, url: url);

/// The kind an [AnimatedAsset.auto] request is: its bytes (a PAG header wins),
/// else the name the backend gave, else the extension of where it is read from.
AssetKind assetKindOfRequest(AnimatedAssetRequest r) => r.bytes != null
    ? assetKindOfBytes(r.bytes!, declared: r.type, url: r.source)
    : assetKindOf(r.type, url: r.source);

import 'package:flutter/material.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:lottie/lottie.dart';

import '../widgets/happy_network_image.dart';

/// Animated media 1.1.3 on web: the kind is detected from the file
/// content on the server (POST animated-media/detect) when unknown;
/// svga and lottie play in the browser, mp4/image render directly,
/// and vap/alpha/pag are native-only, so web shows the poster/first
/// frame exactly as the package does when playback is unavailable.
enum AnimatedAssetKind { svga, vap, alpha, pag, lottie, mp4, image, unknown }

AnimatedAssetKind animatedKindOf(String? declared, {String? url}) {
  final name = (declared ?? '').trim().toLowerCase();
  final ext = (url ?? '').split('?').first.split('.').last.toLowerCase();
  for (final candidate in [name, ext]) {
    switch (candidate) {
      case 'svga':
      case 'zz':
      case 'zzz':
        return AnimatedAssetKind.svga;
      case 'vap':
        return AnimatedAssetKind.vap;
      case 'alpha':
        return AnimatedAssetKind.alpha;
      case 'pag':
        return AnimatedAssetKind.pag;
      case 'lottie':
      case 'json':
        return AnimatedAssetKind.lottie;
      case 'mp4':
        return AnimatedAssetKind.mp4;
      case 'png':
      case 'jpg':
      case 'jpeg':
      case 'webp':
      case 'gif':
      case 'image':
        return AnimatedAssetKind.image;
    }
  }
  return AnimatedAssetKind.unknown;
}

bool animatedWebPlayable(AnimatedAssetKind kind) =>
    kind == AnimatedAssetKind.svga ||
    kind == AnimatedAssetKind.lottie ||
    kind == AnimatedAssetKind.mp4 ||
    kind == AnimatedAssetKind.image;

class AnimatedAsset extends StatelessWidget {
  const AnimatedAsset({
    super.key,
    required this.url,
    this.declaredType,
    this.posterUrl,
    this.width,
    this.height,
    this.fit = BoxFit.contain,
  });

  final String url;
  final String? declaredType;
  final String? posterUrl;
  final double? width;
  final double? height;
  final BoxFit fit;

  @override
  Widget build(BuildContext context) {
    final kind = animatedKindOf(declaredType, url: url);
    switch (kind) {
      case AnimatedAssetKind.svga:
        return SizedBox(
          width: width,
          height: height,
          child: SVGAEasyPlayer(resUrl: url),
        );
      case AnimatedAssetKind.lottie:
        return _LottieWebView(url: url, width: width, height: height);
      case AnimatedAssetKind.image:
      case AnimatedAssetKind.mp4:
        return HappyNetworkImage(url,
            width: width, height: height, fit: fit);
      case AnimatedAssetKind.vap:
      case AnimatedAssetKind.alpha:
      case AnimatedAssetKind.pag:
      case AnimatedAssetKind.unknown:
        // Native-only formats: poster/first frame on web.
        if (posterUrl != null && posterUrl!.isNotEmpty) {
          return HappyNetworkImage(posterUrl!,
              width: width, height: height, fit: fit);
        }
        return SizedBox(
          width: width,
          height: height,
          child: const Center(
            child: Text('المعاينة غير متاحة لهذه الصيغة',
                textAlign: TextAlign.center),
          ),
        );
    }
  }
}

/// Lottie plays on web through the lottie package (package player).
class _LottieWebView extends StatelessWidget {
  const _LottieWebView({required this.url, this.width, this.height});
  final String url;
  final double? width;
  final double? height;

  @override
  Widget build(BuildContext context) {
    return Lottie.network(
      url,
      width: width,
      height: height,
      fit: BoxFit.contain,
      errorBuilder: (context, error, stackTrace) => SizedBox(
        width: width,
        height: height,
        child: const Center(
            child: Text('المعاينة غير متاحة لهذه الصيغة')),
      ),
    );
  }
}

import 'package:general/src/features/animated_media/asset_files.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_pag_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/animated_media/widgets/lottie_widget.dart';
import 'package:general/src/features/animated_media/asset_kind.dart';
import 'package:general/src/core/index.dart';

/// The player a room/live profile card frame needs. A PAG header wins, then a
/// `.svga` file, then the declared type; a VAP frame whose address is not a
/// video can only be shown as an image (a paid VIP frame used to vanish).
AssetKind profileFrameKind(String vipType, String vipImage) {
  final declared = assetKindOf(vipType, url: vipImage);
  if (declared == AssetKind.pag) return AssetKind.pag;
  if (isSvgaFile(vipImage)) return AssetKind.svga;
  if (declared == AssetKind.vap && !isVideoFile(vipImage)) return AssetKind.image;
  return declared;
}

/// The animation a profile card draws behind itself, one widget for the room
/// and for live: one player per frame type (PAG, SVGA, MP4, VAP, alpha, still
/// image). [onError] runs when the chosen player cannot load the frame.
Widget profileFrameMedia({
  required String vipType,
  required String vipImage,
  required double width,
  required VoidCallback onError,
}) {
  switch (profileFrameKind(vipType, vipImage)) {
    case AssetKind.pag:
      return CachePagWidget(url: vipImage, width: width);
    case AssetKind.svga:
      return CacheSvgaWidget(
        url: vipImage,
        boxFit: BoxFit.fill,
        width: width,
        pauseWhenHidden: true,
        detectError: onError,
      );
    case AssetKind.mp4:
      return CacheVideoWidget(
        videoUrl: vipImage,
        width: width,
        isReels: true,
        detectError: onError,
      );
    case AssetKind.vap:
      return CachedVapWidget(
        isLoop: true,
        url: vipImage,
        width: width,
        pauseWhenHidden: true,
        detectError: onError,
      );
    case AssetKind.alphaMp4:
      return CacheAlphaWidget(
        url: vipImage,
        width: width,
        isLoop: true,
        pauseWhenHidden: true,
        detectError: onError,
      );
    case AssetKind.lottie:
      return CacheLottieWidget(url: vipImage, width: width, detectError: onError);
    case AssetKind.image:
    case AssetKind.unknown:
      return ImageViewWidget(
        url: vipImage,
        boxFit: BoxFit.cover,
        width: width,
        heightLoading: 100.h,
        widthLoading: width,
        centerShimmer: true,
        hideStates: false,
        isStopLoadingAndError: false,
        detectError: () {
          Methods.printLog('ProfileFrame detectError ');
          onError();
        },
      );
  }
}

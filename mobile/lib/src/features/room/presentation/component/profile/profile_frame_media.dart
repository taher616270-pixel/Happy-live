import 'package:general/src/features/animated_media/asset_files.dart';
import 'package:general/src/features/animated_media/asset_kind.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_pag_widget.dart';
import 'package:general/src/features/animated_media/widgets/vap_frame_with_fallback.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';

/// The frame of a profile sheet that is only as tall as its data: the frame keeps the size it always had (so it is never squeezed or
/// stretched), starts at the top (its ornament stays whole) and the sheet clips what is below its own bottom edge.
Widget profileFrameBox({required Widget frame, required double top, required double referenceHeight}) => Positioned(
      top: -top,
      left: 0,
      right: 0,
      bottom: 0,
      child: IgnorePointer(
        child: ClipRect(
          child: OverflowBox(
            alignment: Alignment.topCenter,
            minHeight: referenceHeight,
            maxHeight: referenceHeight,
            child: frame,
          ),
        ),
      ),
    );

/// The animation a room profile card draws behind itself: one player per
/// frame type (PAG, SVGA, MP4, VAP, alpha, still image). Shared by both
/// profile bodies so the choice is made, and tested, in one place.
/// [onError] runs when the chosen player cannot load the frame.
Widget profileFrameMedia({
  required String vipType,
  required String vipImage,
  required double width,
  required VoidCallback onError,
  /// Runs when a VAP frame could not be played in any way: the card takes its own background (null: [onError]).
  VoidCallback? onNoFrame,
}) =>
    assetKindOf(vipType, url: vipImage) == AssetKind.pag
        ? CachePagWidget(url: vipImage, width: width)
        : isSvgaFile(vipImage)
        ? CacheSvgaWidget(
          url: vipImage,
          boxFit: BoxFit.fill,
          width: width,
          pauseWhenHidden: true,
          detectError: () {
            onError();
          },
        )
        : vipType == 'mp4'
        ? CacheVideoWidget(
          videoUrl: vipImage,
          width: width,
          isReels: true,
          detectError: () {
            onError();
          },
        )
        // كان ناقص: حارس isVideoFile موجود في new_profile_body.dart (ثيم ١)
        // وفي test_items_controller.dart وvip_body_item.dart، وناقص هنا —
        // وده الثيم الافتراضي. من غيره أي إطار نوعه vap بمسار مش فيديو
        // بيروح لـCachedVapWidget ويتعرض فاضي بدل ما ينزل على المسار
        // التالي في السلسلة. إطار VIP مدفوع كان بيختفي.
        : vipType == 'vap' && isVideoFile(vipImage)
        ? VapFrameWithFallback(url: vipImage, width: width, onNoFrame: onNoFrame ?? onError)
        : vipType == 'alpha'
        ? CacheAlphaWidget(
          url: vipImage,
          width: width,
          isLoop: true,
          pauseWhenHidden: true,
          detectError: () {
            onError();
          },
        )
        : ImageViewWidget(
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

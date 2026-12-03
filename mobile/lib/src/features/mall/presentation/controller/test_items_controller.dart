import 'package:general/src/features/mall/test_mall_bag_param.dart';
import 'package:general/src/features/mall/bag_types.dart';
import 'package:general/src/features/mall/mall_strings.dart';
import 'package:general/src/features/mall/presentation/component/chat_bubble_box.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/mall/presentation/component/custom_avatar.dart';
import 'package:general/src/features/mall/look_preview.dart';
import 'package:general/src/features/animated_media/asset_kind.dart';
import 'package:general/src/features/animated_media/widgets/cache_pag_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';

class TestItemsController {
  // Create a private constructor
  TestItemsController._privateConstructor();

  // Create a static instance variable
  static final TestItemsController _instance =
      TestItemsController._privateConstructor();

  // Provide a static getter to access the singleton instance
  static TestItemsController get instance => _instance;

  void onMallCardTap(
    BuildContext context,
    TestMallBagParam param,
    MallOrBagType type,
  ) {
    if (type == MallOrBagType.intro) {
      _showSvgDialog(context, param);
    }
    if (type == MallOrBagType.frame) {
      _showFrameDialog(context, param);
    }
    if (type == MallOrBagType.wabble) {
      _showWabbleDialog(context, param);
    }
    if (type == MallOrBagType.bubble) {
      _showBubbleDialog(context, param);
    }
    if (type == MallOrBagType.profileFrame) {
      _showProfileFrameDialog(context, param);
    }
  }

  /// The profile-frame preview is the profile card of the feature that draws it (app#203), asked
  /// through [lookPreviewFor]; without one it is the plain frame.
  void _showProfileFrameDialog(BuildContext context, TestMallBagParam param) {
    final preview =
        lookPreviewFor(LookPreviewKind.profileFrame, context, param);
    if (preview == null) return _showFrameDialog(context, param);
    svgDialog(context: context, widget: preview);
  }

  void _showFrameDialog(BuildContext context, TestMallBagParam param) {
    svgDialog(
      context: context,
      widget: Stack(
        children: [
          Center(
            child: CustomAvatar(
              image: MyDataModel.getInstance().profile?.image ?? "",
              name: MyDataModel.getInstance().name ?? '',
              size: 90.h,
            ),
          ),
          Center(
            child: framePreviewMedia(param),
          )
        ],
      ),
    );
  }

  /// The wabble is previewed with the SAME widget the feature that draws it uses and with
  /// the current user's own name and picture (app#183), asked by kind; without
  /// one it is the plain media.
  void _showWabbleDialog(BuildContext context, TestMallBagParam param) {
    final preview = lookPreviewFor(LookPreviewKind.entrance, context, param);
    svgDialog(
      context: context,
      widget: Center(child: preview ?? framePreviewMedia(param)),
    );
  }

  void _showSvgDialog(BuildContext context, TestMallBagParam param) {
    svgDialog(
      context: context,
      widget: Stack(
        children: [
          param.type == "alpha"
              ? CacheAlphaWidget(
                  url: EndPoints.getImage(param.svg),
                  height: ScreenUtil().screenHeight,
                  width: ScreenUtil().screenWidth,
                  isLoop: true,
                )
              : param.type == "vap"
                  ? IgnorePointer(
                      child: CachedVapWidget(
                        isLoop: true,
                        url: EndPoints.getImage(
                          param.svg ?? '',
                        ),
                      ),
                    )
                  : (param.type ?? "") == "svga" ||
                          (param.type ?? "") == ".zz" ||
                          (param.type ?? "") == ".zzz"
                      ? CacheSvgaWidget(url: param.svg ?? '')
                      : (param.type ?? "") == "mp4"
                          ? CacheVideoWidget(
                              videoUrl: EndPoints.getImage(param.svg ?? ''),
                              isReels: true,
                              // A bag preview: one pass and then release the
                              // player. It is not a gift and owns nothing.
                              playOnce: true,
                            )
                          : ImageViewWidget(
                              url: param.svg ?? '',
                            ),
        ],
      ),
    );
  }

  void _showBubbleDialog(BuildContext context, TestMallBagParam param) {
    AppDialog.open<void>(
      context: context,
      builder: (context) {
        return Stack(
          alignment: AlignmentDirectional.center,
          children: [
            // 60.hBox,
            ChatBubbleBox(
              url: param.image ?? '',
              child: TextWidget(
                MallStrings.helloEveryone,
                style: context.bodyMedium.bold
                    .colorExt(ColorManager.textPrimary),
              ),
            ),
          ],
        );
      },
    );
  }

  Future<void> svgDialog({
    required BuildContext context,
    required Widget widget,
    Color? color,
  }) {
    return showGeneralDialog(
      context: context,
      barrierLabel: "",
      barrierDismissible: true,
      transitionDuration: const Duration(milliseconds: 400),
      barrierColor: AppRole.shadow(0.5),
      transitionBuilder: (context, animation, secondaryAnimation, child) {
        return fromBottom(animation, secondaryAnimation, child);
      },
      pageBuilder: (context, animation, secondaryAnimation) {
        return Align(
          alignment: const Alignment(0, 1),
          child: Material(
            type: MaterialType.transparency,
            child: widget,
          ),
        );
      },
    );
  }

  fromBottom(Animation<double> animation, Animation<double> secondaryAnimation,
      Widget child) {
    return SlideTransition(
      position: Tween<Offset>(
        end: Offset.zero,
        begin: const Offset(1.0, 0.0),
      ).animate(animation),
      child: child,
    );
  }
}

/// The animation inside the frame / aperture preview dialog, by the ware's
/// animation type.
@visibleForTesting
Widget framePreviewMedia(TestMallBagParam param) =>
    assetKindOf(param.type, url: param.svg) == AssetKind.pag
                ? CachePagWidget(
                    url: param.svg ?? '',
                    height: 170.h,
                    width: 170.h,
                    fallback: ImageViewWidget(
                      url: param.image ?? '',
                      height: 170.h,
                      width: 170.h,
                    ),
                  )
                : param.type == "alpha"
                ? CacheAlphaWidget(
                    url: EndPoints.getImage(param.svg),
                    height: 170.h,
                    width: 170.h,
                    isLoop: true,
                  )
                : (param.type ?? "") == "svga" || (param.type ?? "") == "zz"
                    ? CacheSvgaWidget(
                        url: param.svg ?? '',
                        height: 170.h,
                      )
                    : (param.type ?? "") == "vap"
                        ? CachedVapWidget(
                            url: EndPoints.getImage(param.svg ?? ''),
                            height: 170.h,
                            width: 170.h,
                            isLoop: true,
                          )
                        : (param.type ?? "") == "mp4"
                            ? CacheVideoWidget(
                                videoUrl: EndPoints.getImage(param.svg ?? ''),
                                height: 170.h,
                                width: 170.h,
                                isReels: true,
                              )
                            : ImageViewWidget(
                                url: param.svg ?? '',
                                height: 170.h,
                                width: 170.h,
                              );

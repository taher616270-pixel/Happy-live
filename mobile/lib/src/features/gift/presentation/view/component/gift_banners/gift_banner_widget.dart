import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/features/gift/gift_assets.dart';
import 'package:general/src/features/gift/presentation/controller/gift_controller.dart';
import 'dart:io';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/svga_movie_cache.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/presentation/bloc/banners_bloc/banners_bloc.dart';
import 'package:general/src/features/gift/presentation/bloc/banners_bloc/banners_event.dart';
import 'dart:ui' as ui;
import 'package:flutter_svga/flutter_svga.dart';


class GiftBannerWidgetNew extends StatefulWidget {
  final String sendImage;
  final String receiverImage;
  final String giftImage;
  final bool isPassword;
  final String giftPrice;
  final String speed;

  /// The strip the server chose for this gift (`banner_img` / `banner_type` of the banner payload). Empty means
  /// "none chosen": the strip the app carries is drawn, as before the server could choose.
  final String bannerImage;
  final String bannerType;

  const GiftBannerWidgetNew({
    super.key,
    required this.isPassword,
    required this.sendImage,
    required this.receiverImage,
    required this.giftImage,
    required this.speed,
    required this.giftPrice,
    this.bannerImage = '',
    this.bannerType = '',
  });

  /// Tests only: how the served strip and the carried strip are loaded.
  @visibleForTesting
  static Future<MovieEntity?> Function(String url)? servedLoader;
  @visibleForTesting
  static Future<MovieEntity?> Function(String asset)? carriedLoader;

  @override
  State<GiftBannerWidgetNew> createState() => _GiftBannerWidgetNewState();
}

class _GiftBannerWidgetNewState extends State<GiftBannerWidgetNew>
    with SingleTickerProviderStateMixin {
  late SVGAAnimationController animationController;
  final AssetCacheManager _assetCacheManager = AssetCacheManager();
  @override
  void initState() {
    animationController = SVGAAnimationController(vsync: this);
    getAnimation();
    super.initState();
  }

  Future<String> _loadCachedOrRemoteAsset(String path) async {
    File? assetFile;
    try {
      assetFile = await _assetCacheManager.getCachedAsset(
        path,
      );
      if (assetFile != null) {
        path = assetFile.path;
      }
    } catch (error) {
      Methods.printLog("failed_to_load_asset");
    }
    return assetFile?.path ?? "";
  }

  @override
  void dispose() {
    animationController.dispose();
    super.dispose();
  }

  void getAnimation() async {
    final videoItem = await _loadMovie();
    if (videoItem == null) return;

    animationController.videoItem = videoItem;

    if (widget.speed == "fast") {
      animationController.duration = const Duration(seconds: 2);
    }

    String senderImage =
        await _loadCachedOrRemoteAsset(widget.sendImage);
    String receiverImage =
        await _loadCachedOrRemoteAsset(widget.receiverImage);
    if (senderImage.isEmpty) {
      try {
        await animationController.videoItem?.dynamicItem.setImageWithUrl(
            EndPoints.getImage(widget.sendImage), "avator2");
      } catch (e) {
        debugPrint('Error loading sender avatar image: $e');
      }
    } else {
      // Same guard as the receiver branch — corrupt cached file must not
      // crash the banner.
      try {
        final File imageFile = File(senderImage);
        final Uint8List imageBytes = await imageFile.readAsBytes();
        final ui.Image image =
            await decodeImageFromList(imageBytes.buffer.asUint8List());
        animationController.videoItem?.dynamicItem.setImage(image, "avator2");
      } catch (e) {
        debugPrint('Error decoding sender avatar file: $e');
      }
    }
    if (receiverImage.isEmpty) {
      try {
        await animationController.videoItem?.dynamicItem.setImageWithUrl(
            EndPoints.getImage(widget.receiverImage), "avator1");
      } catch (e) {
        debugPrint('Error loading receiver avatar image: $e');
      }
    } else {
      // Guarded like the URL branch: a corrupt/partial cached avatar file
      // threw "Invalid image data" and crashed the banner (Crashlytics
      // ae877441, 18 events). A bad avatar must never kill the banner.
      try {
        final File imageFile = File(receiverImage);
        final Uint8List imageBytes = await imageFile.readAsBytes();
        final ui.Image image =
            await decodeImageFromList(imageBytes.buffer.asUint8List());
        animationController.videoItem?.dynamicItem.setImage(image, "avator1");
      } catch (e) {
        debugPrint('Error decoding receiver avatar file: $e');
      }
    }

    animationController.videoItem?.dynamicItem.setText(
        TextPainter(
            text: TextSpan(
          children: [
            TextSpan(
                text: ' ${GiftStrings.received.tr()} ',
                style: context.bodyMedium.colorExt(AppRole.onDark).size(30)),
            TextSpan(
                text:
                    GiftStrings.priceCoins.tr(namedArgs: {'price': widget.giftPrice.isNotEmpty ? widget.giftPrice.length > 8 ? widget.giftPrice.substring(0, 7) : widget.giftPrice : ''}),
                style: context.bodyMedium.colorExt(AppRole.onDark).size(30)),
          ],
        )),
        'name');

    if (!mounted) return;

    animationController.forward().whenComplete(() {
      if (!mounted) return;
      animationController.clear();
      di<ShowBannersBloc>().add(const ShowBannerInAppEvent(bannerData: {}));
      if (GiftController().userBannerData.isNotEmpty) {
        GiftController().userBannerData.removeAt(0);
      }
      Future.delayed(
        const Duration(milliseconds: 300),
        () => GiftController().advanceQueue(),
      );
    });
  }

  /// The strip the server chose when it can be drawn here, else the one the app carries. A served strip that fails to load
  /// (offline, a bad file) is not a missing banner: the carried one is drawn.
  Future<MovieEntity?> _loadMovie() async {
    final served = GiftBannerSource.servedUrl(widget.bannerImage, widget.bannerType);
    if (served != null) {
      try {
        final movie = await (GiftBannerWidgetNew.servedLoader ?? SvgaMovieCache.instance.loadFromUrl)(served);
        if (movie != null) return movie;
      } catch (e) {
        debugPrint('Served gift banner failed, drawing the carried one: $e');
      }
    }
    return (GiftBannerWidgetNew.carriedLoader ?? SvgaMovieCache.instance.loadFromAsset)(getBannerImage());
  }

  String getBannerImage() {
    if (int.parse(widget.giftPrice) <= 10000) {
      return GiftAssets.bannerBg1;
    } else if (int.parse(widget.giftPrice) <= 20000) {
      return GiftAssets.bannerBg2;
    } else {
      return GiftAssets.bannerBg3;
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      width: ScreenUtil().screenWidth,
      height: 80.h,
      color: ColorManager.transparent,
      child: SVGAImage(
        animationController,
        fit: BoxFit.cover,
      ),
    );
  }
}

/// Which strip the server sent. This widget draws SVGA strips (the avatars and the price are drawn into them by name), so a strip of
/// another type is not served here and the carried one is drawn.
class GiftBannerSource {
  const GiftBannerSource._();

  /// The address of the strip to fetch, or null when none should be (nothing sent, or a type this widget cannot draw).
  static String? servedUrl(Object? image, Object? type) {
    final path = image is String ? image.trim() : '';
    final kind = type is String ? type.trim().toLowerCase() : '';
    if (path.isEmpty || kind != 'svga') return null;
    return EndPoints.getImage(path);
  }
}

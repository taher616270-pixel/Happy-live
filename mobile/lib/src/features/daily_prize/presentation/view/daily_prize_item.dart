import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';
import 'package:general/src/features/wallet/presentation/coin_icon.dart';

class DailyPrizeItem extends StatelessWidget {
  const DailyPrizeItem({
    super.key,
    this.day,
    this.image,
    this.name,
    this.takenPrize,
    this.isLastDay,
    this.isThisDay,
    this.size,
  });

  final String? image;

  /// The prize's own words from the server ("500 coins"): shown under its picture.
  final String? name;
  final bool? takenPrize;
  final bool? isLastDay;
  final bool? isThisDay;
  final int? day;
  final double? size;

  /// The name the server gives a coin prize's picture (the wallet's own coin file): that file is the panel's coin image and may not be
  /// uploaded on a server, so a coin prize draws the app's coin, which has a baked fallback, and never asks storage for it.
  static const coinImage = 'coin.png';

  @override
  Widget build(BuildContext context) {
    // [primary] already resolves per theme (zujaji's primary IS its pink CTA
    // now), so no per-theme special case is needed.
    final highlightColor = ColorManager.primary;

    return InkWell(
      borderRadius: AppRadius.full.radius,
      child: Container(
        height: 128.h,
        margin: context.paddingSymmetric(horizontal: AppSpace.xs),
        decoration: ColorManager.cardDecoration(
          border: Border.all(
            color: isThisDay == true
                ? highlightColor
                : ColorManager.transparent,
          ),
          borderRadius: AppRadius.sm.radius,
        ),
        child: Column(
          children: [
            Align(
              alignment: AlignmentDirectional.topStart,
              child: Container(
                padding: context.paddingSymmetric(vertical: 0.6, horizontal: AppSpace.sm),
                decoration: BoxDecoration(
                  color: highlightColor,
                  borderRadius: BorderRadius.only(
                    topLeft: AppLanguage.isRtl ? 0.radiusCircular : AppRadius.sm.radiusCircular,
                    bottomRight: AppLanguage.isRtl ? 0.radiusCircular : AppRadius.sm.radiusCircular,
                    topRight: AppLanguage.isRtl ? AppRadius.sm.radiusCircular : 0.radiusCircular,
                    bottomLeft: AppLanguage.isRtl ? AppRadius.sm.radiusCircular : 0.radiusCircular,
                  ),
                ),
                child: Text(
                  '$day',
                  style: context.bodyMedium.w400.colorExt(ColorManager.buttonTextColor),
                ),
              ),
            ),
            // a day the admin gave no prize shows nothing; every prize that exists has a picture: its own, the coin for coins, or the theme's gift
            Center(child: _art(context, highlightColor)),
            if ((name ?? '').isNotEmpty)
              Padding(
                padding: context.paddingSymmetric(horizontal: AppSpace.xs),
                child: TextWidget(
                  name!,
                  isTranslate: false,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  textAlign: TextAlign.center,
                  style: context.bodySmall.colorExt(ColorManager.textPrimary),
                ),
              ),
            AppSpace.sm.hBox,
            if (takenPrize == true) ...[
              Icon(
                Icons.check,
                color: highlightColor,
                size: 18.h,
              )
            ] else ...[
              AppSpace.xl.hBox,
            ]
          ],
        ),
      ),
    );
  }

  Widget _art(BuildContext context, Color highlightColor) {
    final box = size ?? 40.h;
    final img = image ?? '';
    final hasName = (name ?? '').isNotEmpty;
    if (img.isEmpty && !hasName) return SizedBox(height: box, width: box);
    return SizedBox(
      height: box,
      width: box,
      child: Center(
        child: img == coinImage
            ? CoinIcon(size: box)
            : img.isEmpty
                ? Icon(Icons.card_giftcard, size: box * 0.8, color: highlightColor)
                : img.contains('.svga') || img.contains('.zz')
                    ? CacheSvgaWidget(hideLoadingAndError: false, url: img, width: box, height: box, boxFit: BoxFit.contain)
                    : ImageViewWidget(
                        url: img,
                        height: box,
                        width: box,
                        boxFit: BoxFit.contain,
                        fallbackBuilder: (_) => Icon(Icons.card_giftcard, size: box * 0.8, color: highlightColor),
                      ),
      ),
    );
  }
}

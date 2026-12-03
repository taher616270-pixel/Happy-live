import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/features/daily_prize/daily_prize_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';

class DailyPrizePicked extends StatelessWidget {
  final String image;
  final String name;

  const DailyPrizePicked({
    super.key,
    required this.image,
    required this.name,
  });

  @override
  Widget build(BuildContext context) {
    // [primary] already resolves per theme (zujaji's primary IS its pink CTA
    // now), so no per-theme special case is needed.
    final highlightColor = ColorManager.primary;

    return Container(
      width: ScreenUtil().screenWidth,
      decoration: ColorManager.cardDecoration(
        borderRadius: AppRadius.lg.radius,
      ),
      child: Container(
        width: ScreenUtil().screenWidth,
        decoration: ColorManager.cardDecoration(
          borderRadius: AppRadius.lg.radius,
        ),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          mainAxisSize: MainAxisSize.min,
          children: [
            AppSpace.lg.hBox,
            Padding(
              padding: context.paddingSymmetric(horizontal: AppSpace.xl),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  SizedBox(
                    width: 200.w,
                    child: TextWidget(
                      DailyPrizeStrings.youGetYourPrizeSuccess.tr(),
                      style: context.bodyLarge.bold.colorExt(highlightColor),
                      textAlign: TextAlign.center,
                    ),
                  ),
                ],
              ),
            ),
            AppSpace.sm.hBox,
            (image.contains(".svga") || image.contains(".zz"))
                ? CacheSvgaWidget(
                    hideLoadingAndError: false,
                    url: image,
                    height: 100.h,
                    width: 110.w,
                    boxFit: BoxFit.contain,
                  )
                : ImageViewWidget(
                    url: image,
                    height: 100.h,
                    width: 110.w,
                    boxFit: BoxFit.contain,
                  ),
            AppSpace.lg.hBox,
            Center(
              child: TextWidget(
                name,
                style: context.bodyMedium.colorExt(ColorManager.textPrimary),
              ),
            ),
            AppSpace.lg.hBox,
            InkWell(
              onTap: () {
                Navigator.pop(context);
                PlaceActions.fire('profile.complete_info', {
                  'context': context,
                  'user': di<FetchUserDataBloc>().state.userEntity,
                });
              },
              child: Container(
                height: 45.h,
                width: 200.w,
                padding: context.paddingAll(7.5),
                decoration: BoxDecoration(
                  borderRadius: AppRadius.xl.radius,
                  color: highlightColor,
                ),
                child: Center(
                  child: TextWidget(
                    StringManager.confirm.tr(),
                    style: context.bodyMedium
                        .colorExt(ColorManager.buttonTextColor),
                  ),
                ),
              ),
            ),
            AppSpace.lg.hBox,
          ],
        ),
      ),
    );
  }
}

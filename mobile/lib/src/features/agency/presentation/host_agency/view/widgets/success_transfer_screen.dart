import 'package:general/src/features/agency/agency_params.dart';

import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/agency_assets.dart';
import 'package:general/src/core/index.dart';

class SuccessTransferScreen extends StatelessWidget {
  final SuccessTransferScreenParam param;

  const SuccessTransferScreen({super.key, required this.param});

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      extendBodyBehindAppBar: true,
      resizeToAvoidBottomInset: false,
      title: AgencyStrings.balanceTransfer.tr(),
      body: Padding(
        padding: context.paddingSymmetric(horizontal: 30),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              200.hBox,
              Image.asset(AgencyAssets.success, scale: 3),
              Padding(
                padding: context.paddingAll(10),
                child: TextWidget(
                  AgencyStrings.transferSuccess.tr(),
                  style: context.bodyMedium.size(18).w600
                ),
              ),
              TextWidget(
                AgencyStrings.transferSuccessHint.tr(),
                textAlign: TextAlign.center,
                style: context.bodyMedium.size(13).colorExt(ColorManager.secondaryText),
              ),
              Padding(
                padding: context.paddingSymmetric(vertical: 20),
                child: Container(
                    color: AppRole.textSecondary,
                    height: 1,
                    width: ScreenUtil().screenWidth),
              ),
              Padding(
                padding: context.paddingAll(10),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    TextWidget(
                      AgencyStrings.transferAmount.tr(),
                      style: context.bodyMedium.colorExt(ColorManager.secondaryText),
                    ),
                    param.isCoins
                        ? Row(
                            children: [
                              PlaceWidget('wallet.coin_icon', args: {'size': 18.h, 'fallbackAsset': AgencyAssets.mallCoin}),
                              3.wBox,
                              TextWidget(
                                param.value,
                              )
                            ],
                          )
                        : TextWidget(
                            '\$ ${param.value}',
                          )
                  ],
                ),
              ),
              30.hBox,
              AppButton.solid(
                width: 200.w,
                height: 45.h,
                onTap: () => Navigator.pop(context),
                title: AgencyStrings.done.tr(),
                buttonColor: ColorManager.primary,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

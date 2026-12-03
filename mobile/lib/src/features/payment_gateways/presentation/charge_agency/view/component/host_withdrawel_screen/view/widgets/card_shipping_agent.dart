part of 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/host_withdrawel_screen/view/host_withdrawel_screen.dart';

class CardShippingAgent extends StatelessWidget {
  final ShippingAgentsFullDataEntity shippingAgentsFullDataEntity;
  final bool isDollarsValue;
  final void Function()? withdrawelOnPressed;
  final bool stopTransferButton;
  final bool? isFromSearchScreens;

  const CardShippingAgent(
      {super.key,
      required this.shippingAgentsFullDataEntity,
      this.withdrawelOnPressed,
      required this.isDollarsValue,
      required this.stopTransferButton,
      this.isFromSearchScreens});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () {
        di<GetChargeAgencyBloc>().add(
          GetChargeAgencyEvent(
              agencyId: shippingAgentsFullDataEntity.id, isFirstLoading: true),
        );
        Navigator.push(context, MaterialPageRoute(
          builder: (context) {
            return ShowShippingAgency(
              agencyData: null,
              isProfile: true,
              id: shippingAgentsFullDataEntity.id,
            );
          },
        ));
      },
      child: Container(
        margin: context.paddingSymmetric(
          vertical: 3,
        ),
        padding: context.paddingSymmetric(
          horizontal: 5,
          vertical: 3,
        ),
        decoration: BoxDecoration(
            color: ColorManager.surfaceCardColor, borderRadius: 15.radius),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.spaceEvenly,
          children: [
            InkWell(
              onTap: () {
                if (isFromSearchScreens == false) {
                  Methods().userProfileNavigator(
                    context: context,
                    userId: shippingAgentsFullDataEntity.ownerId.toString(),
                  );
                }
              },
              child: EntityImage(
                image: shippingAgentsFullDataEntity.image ?? '',
                name: shippingAgentsFullDataEntity.name ?? '',
                boxFit: BoxFit.cover,
                size: 54.r,
              ),
            ),
            const Spacer(
              flex: 1,
            ),
            10.wBox,
            Column(
              mainAxisAlignment: MainAxisAlignment.start,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Container(
                  constraints: BoxConstraints(maxWidth: 170.w),
                  child: Text(
                    shippingAgentsFullDataEntity.name ?? '',
                    style:
                        context.bodyMedium.w700.size(14).colorExt(ColorManager.textPrimary),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                DecoratedIdView(value: shippingAgentsFullDataEntity.id.toString(), color: shippingAgentsFullDataEntity.imageColorEntity?.color, animation: shippingAgentsFullDataEntity.imageColorEntity?.animation, copyable: true != false, textStyle: context.bodyMedium.size(11).w500.colorExt(
                        ColorManager.secondaryText), plainColor: ColorManager.secondaryText, mainAxisAlignment: MainAxisAlignment.start),
                Text(
                  '${ChargeAgencyStrings.successfulOperation.tr()}: ${shippingAgentsFullDataEntity.chargeCount}',
                  style: context.bodyMedium.w400
                      .size(14)
                      .colorExt(ColorManager.secondaryText),
                ),
                if (shippingAgentsFullDataEntity.paymentMethods.isNotEmpty)
                  Padding(
                    padding: EdgeInsets.only(top: AppSpace.xs.h),
                    child: AgencyPaymentMethodsStrip(methods: shippingAgentsFullDataEntity.paymentMethods),
                  ),
              ],
            ),
            const Spacer(
              flex: 5,
            ),
            SizedBox(
              width: ScreenUtil().screenWidth * 0.20,
              child: Column(
                children: [
                  CommunicationButtonBody(
                    data: shippingAgentsFullDataEntity,
                    isFromSearchScreens: isFromSearchScreens,
                  ),
                  if (!stopTransferButton &&
                  withdrawelOnPressed != null &&
                  salaryWithdrawalOpen() &&
                      (isDollarsValue ||
                          ((
                              // shippingAgentsFullDataEntity.id !=
                              //     MyDataModel.getInstance().id &&
                              shippingAgentsFullDataEntity.ownerId !=
                                  MyDataModel.getInstance().id)))) ...[
                    5.hBox,
                    WithdrawalButtonBody(
                      data: shippingAgentsFullDataEntity,
                      onPressed: withdrawelOnPressed,
                    ),
                  ]
                ],
              ),
            )
          ],
        ),
      ),
    );
  }
}

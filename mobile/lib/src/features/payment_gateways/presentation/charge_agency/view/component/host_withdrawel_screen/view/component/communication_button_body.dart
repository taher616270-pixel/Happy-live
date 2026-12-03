part of 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/host_withdrawel_screen/view/host_withdrawel_screen.dart';

class CommunicationButtonBody extends StatelessWidget {
  const CommunicationButtonBody(
      {super.key, required this.data, this.isFromSearchScreens});

  final bool? isFromSearchScreens;
  final ShippingAgentsFullDataEntity data;

  @override
  Widget build(BuildContext context) {
    return AppButton.styled(
      onPressed: () => openAgencyOwnerChat(
        context,
        ownerId: data.ownerId,
        name: data.ownerName,
        image: data.ownerImage,
      ),
      title: ChargeAgencyStrings.chatContact.tr(),
      padding: context.paddingSymmetric(vertical: 2),
      paddingButton: context.paddingZero(),
      // width: ScreenUtil().screenWidth * 0.27,
      height: ScreenUtil().screenHeight * 0.035,
      radius: 20.r,
      backgroundColor: ColorManager.transparent,
      borderColor: AppRole.primaryEdge,
      titleColor: AppRole.actionInk,
      isFittedBox: false,
      fontSize: 9,
    );
  }
}

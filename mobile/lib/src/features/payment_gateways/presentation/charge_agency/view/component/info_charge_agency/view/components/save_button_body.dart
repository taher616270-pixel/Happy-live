part of 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/info_charge_agency/view/info_charge_agency_screen.dart';

class SaveButtonBody extends StatelessWidget {
  const SaveButtonBody({
    super.key,
    required this.bloc,
    required this.state,
  });

  final UpdateChargeAgencyBloc bloc;
  final GetChargeAgencyStates state;

  @override
  Widget build(BuildContext context) {
    return AppButton.styled(
      onPressed: () {
        if (di<UpdateChargeAgencyBloc>().state.pathImg.isNotEmpty) {
          bloc.add(
            UpdateChargeAgencyEvent(
              context: context,
              agencyId:
                  di<GetChargeAgencyBloc>().state.myChargeAgencyData?.id ?? 0,
            ),
          );
        } else {
          AppToast.error(context, ChargeAgencyStrings.addSomeData2.tr());
        }
      },
      title: StringManager.save.tr(),
      height: 55.h,
      width: 200.w,
      elevation: 0,
      backgroundColor: AppRole.accent,
      titleColor: AppRole.onAccent,
    );
  }
}

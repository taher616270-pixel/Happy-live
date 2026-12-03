
part of 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/details_charge_agency/view/details_charge_agency_screen.dart';
class _TabBarBody extends StatelessWidget {
  const _TabBarBody({required this.controller});

  final TabController controller;

  @override
  Widget build(BuildContext context) {
    return AppTabBar(
      controller: controller,
      tabs: [
        Text(StringManager.send.tr()),
        Text(ChargeAgencyStrings.received.tr()),
      ],
    );
  }
}

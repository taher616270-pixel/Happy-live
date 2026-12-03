import 'package:flutter/material.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/info_charge_agency/bloc/manager_get_charge_agency_info/get_charge_agency_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/search_agency_screen/view/show_shipping_agency.dart';

/// `shipping_agency:<id>` from an H5 page (core's `WebViewEvents`): opens that shipping agency's page.
void openShippingAgencyFromWeb(String agencyId) {
  di<GetChargeAgencyBloc>().add(
    GetChargeAgencyEvent(agencyId: int.parse(agencyId), isFirstLoading: true),
  );
  final context = SafeNavigator.context;
  if (context == null) return;
  Navigator.push(
    context,
    MaterialPageRoute(
      builder: (context) {
        return ShowShippingAgency(
          agencyData: null,
          isProfile: true,
          id: int.parse(agencyId),
        );
      },
    ),
  );
}

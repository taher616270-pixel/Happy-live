import 'package:general/src/features/payment_gateways/domain/my_shipping_agency.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:flutter/material.dart';

import 'package:general/src/components/agency_kit/host_agency_visibility.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/info_charge_agency/bloc/manager_get_charge_agency_info/get_charge_agency_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/search_agency_screen/view/show_shipping_agency.dart';

const String shippingAgencyProfileSectionId = 'shipping_agency';

/// The viewed user's shipping agency, as a block of the visitor profile's relation tab. The profile page feeds
/// `shippingAgencyField.parse(subject.data['shipping_agency'])` (the user's [MyShippingAgencyEntity]); no agency, or the panel hiding the agency
/// doors, draws nothing.
final UserProfileSection shippingAgencyProfileSection = UserProfileSection(
  id: shippingAgencyProfileSectionId,
  order: 20,
  subjectBuilder: (context, subject) {
    final agency = shippingAgencyField.parse(subject.data['shipping_agency']);
    if (agency is! MyShippingAgencyEntity || !HostAgencyVisibility.visible) {
      return const SizedBox.shrink();
    }
    return _ShippingAgencyBlock(agency: agency);
  },
);

class _ShippingAgencyBlock extends StatelessWidget {
  const _ShippingAgencyBlock({required this.agency});

  final MyShippingAgencyEntity agency;

  void _open(BuildContext context) {
    di<GetChargeAgencyBloc>().add(
      GetChargeAgencyEvent(agencyId: agency.id, isFirstLoading: true),
    );
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => ShowShippingAgency(
          agencyData: null,
          isProfile: true,
          id: agency.id,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final title = agency.name ?? '';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          ChargeAgencyStrings.chargeAgency.tr(),
          style: context.titleMedium.w700.colorExt(AppRole.textPrimary),
        ),
        AppSpace.sm.hBox,
        AppListRow(
          title: title,
          onTap: () => _open(context),
          leading: ClipRRect(
            borderRadius: BorderRadius.circular(AppRadius.sm.r),
            child: ImageViewWidget(
              url: EndPoints.getImage(agency.img ?? ''),
              displayName: title,
              height: 55.h,
              width: 55.w,
              boxFit: BoxFit.cover,
            ),
          ),
        ),
      ],
    );
  }
}

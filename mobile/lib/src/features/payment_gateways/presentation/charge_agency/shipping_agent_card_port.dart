import 'package:flutter/material.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/payment_gateways/data/model/shipping_agents_full_data.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/host_withdrawel_screen/view/host_withdrawel_screen.dart';

/// The shipping-agent card other features draw (the agencies' "send to a shipping agent" search) through the
/// `charge.shipping_cards` place, entry `charge_agency`. The caller hands the plain values `agent` (a map: `id, name, image,
/// owner_id, owner_image, owner_name, phone, uid, payment_getaway` (list of maps), `countries` (list of maps), `frame,
/// frame_id, level, vip, charge_count`; a missing key reads as absent), `isDollarsValue` and `onTransfer`.
final PlaceEntry chargeAgencyAgentCard = PlaceEntry(
  id: 'charge_agency',
  data: {
    'builder': (BuildContext context, Map<String, Object?> args) =>
        CardShippingAgent(
          isDollarsValue: args['isDollarsValue'] == true,
          shippingAgentsFullDataEntity: ShippingAgentsFullDataModel.fromMap(
              Map<String, dynamic>.from(args['agent'] as Map)),
          isFromSearchScreens: true,
          stopTransferButton: false,
          withdrawelOnPressed: args['onTransfer'] as VoidCallback,
        ),
  },
);

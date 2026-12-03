import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/payment_gateways/charge_agency_config.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/host_withdrawel_screen/view/host_withdrawel_screen.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';

/// "Shipping from the agency" as a way to top up the wallet: the row the coins
/// screen used to draw by hand, now an entry of the `wallet.topup` place the wallet screen
/// reads. Same switch as before: shown unless the
/// panel's `is_show_shipping_agencies` is off.
const String chargeAgencyTopUpId = 'charge_agency';

bool _showChargeAgencies(BuildContext context) =>
    chargeAgenciesShown.value;

void _openChargeAgencies(BuildContext context) {
  showAppBottomSheet(
    context, bare: true,
    // HostWithdrawelScreen's scaffold is transparent while the panel paints
    // the page; as a modal it needs its own opaque fill.
    child: ColoredBox(
      color: ColorManager.sheetBg,
      child: const HostWithdrawelScreen(
        param: CoinsScreenParam(
          stopTransferButton: true,
          isFromCoinsScreen: true,
        ),
      ),
    ),
  );
}

final PlaceEntry chargeAgencyTopUp = PlaceEntry(
  id: chargeAgencyTopUpId,
  order: 10,
  data: {
    'titleKey': ChargeAgencyStrings.shippingFromTheAgency,
    'onTap': _openChargeAgencies,
    'visible': _showChargeAgencies,
  },
);

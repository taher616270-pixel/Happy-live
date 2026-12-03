import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/charge_target_picker.dart';

/// Whether the paths that pay a salary through a shipping agent (the withdrawal request, the "Transfer" button of an agent card that
/// is handed dollars) are open. They need an earnings wallet the gateways do not own: they are open only when another feature fills the
/// `charge.target` place with its own picker (the one that brings the earnings wallet), and closed in a build with the gateways alone.
bool salaryWithdrawalOpen() => Places.entries('charge.target').any((e) => e.id != chargeAgencyTargetPicker.id);

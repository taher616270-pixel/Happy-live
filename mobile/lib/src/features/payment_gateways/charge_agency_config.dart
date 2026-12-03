import 'package:general/src/components/payload_flag/payload_flag.dart';

/// The panel's switch for topping up from a shipping agency (app-check `is_show_shipping_agencies`). A server that does not send the
/// key means closed, the way it always did; the last answer is kept on the phone for a launch that cannot reach the server.
final PayloadFlag chargeAgenciesShown = PayloadFlag('is_show_shipping_agencies', 'is_show_shipping_agencies');

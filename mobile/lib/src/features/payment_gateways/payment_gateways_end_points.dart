import 'package:general/src/core/index.dart';

/// Endpoints owned by the payment_gateways feature (moved out of the base constants).
abstract final class PaymentGatewaysEndPoints {
  static const String getCoins = "${EndPoints.baseURL}/coins/payment";
  static const String buyCoins = "${EndPoints.baseURL}/coins/buyCoins";
}

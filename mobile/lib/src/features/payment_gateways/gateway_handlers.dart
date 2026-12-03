import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/features/payment_gateways/domain/entities/coins_entity.dart';

/// What an add-on of the payment gateways (Google Play, ...) tells the coin packages about its own gateway. The packages list asks
/// the registry by the gateway's `type` (the `title` the server sends) and never names an add-on: a gateway with no handler is
/// bought through the server link (`coins/buyCoins`), the generic way.
class PaymentGatewayHandler implements SlotEntry {
  const PaymentGatewayHandler({
    required this.id,
    required this.order,
    required this.prepare,
    required this.buy,
    this.feature,
  });

  /// The gateway's type, as the server names it ("google_pay").
  @override
  final String id;
  @override
  final int order;

  /// The add-on's slug: the handler disappears when the server closes it.
  @override
  final String? feature;

  /// Called after every fetch of the packages, with this gateway's row (an empty one when the server did not send it): the place to
  /// ask the store for product details, or to retry purchases that were never confirmed. It must never throw.
  final Future<void> Function(PaymentGatewayEntity gateway) prepare;

  /// Starts the purchase of [coin]. True when the handler took it (the store sheet opened); false leaves it to the generic server link.
  final bool Function(BuildContext context, PaymentGatewayEntity gateway, CoinEntity coin) buy;
}

final SlotRegistry<PaymentGatewayHandler> paymentGatewayHandlers =
    SlotRegistry<PaymentGatewayHandler>('payment.gateway');

/// The handler of one gateway type, or null (open handlers only).
PaymentGatewayHandler? paymentGatewayHandlerFor(String? type) {
  for (final handler in paymentGatewayHandlers.visible()) {
    if (handler.id == type) return handler;
  }
  return null;
}

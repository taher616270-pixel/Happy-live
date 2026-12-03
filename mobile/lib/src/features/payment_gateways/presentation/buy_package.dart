import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/domain/entities/coins_entity.dart';
import 'package:general/src/features/payment_gateways/gateway_handlers.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/buy_coins_bloc/buy_coins_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/buy_coins_bloc/buy_coins_event.dart';

/// The tap on a coin package, for every list that sells one (the wallet's coins tab, the charge agent's recharge screen): the
/// gateway's own handler takes it when it has one (the store sheet), otherwise the server makes the order and answers a link.
void buyGatewayPackage(BuildContext context, PaymentGatewayEntity gateway, CoinEntity coin) {
  final handled = paymentGatewayHandlerFor(gateway.title)?.buy(context, gateway, coin) ?? false;

  if (!handled && !di<BuyCoinsBloc>().state.reqState.isLoading) {
    di<BuyCoinsBloc>().add(BuyCoinsEvent(
      context: context,
      method: gateway.title ?? '',
      productId: coin.id.toString(),
    ));
  }

  AppToast.show(context, '', tone: AppToastTone.success, loading: true);
}

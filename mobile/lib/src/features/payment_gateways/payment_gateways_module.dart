import 'package:general/src/core/base/places.dart';
import 'package:flutter/widgets.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/payment_gateways/data/remotely_data_source/payment_remotely_data_source.dart';
import 'package:general/src/features/payment_gateways/data/repository_imp/payment_repository_imp.dart';
import 'package:general/src/features/payment_gateways/domain/base_repo/payment_base_repo.dart';
import 'package:general/src/features/payment_gateways/domain/use_case/buy_coins_use_case.dart';
import 'package:general/src/features/payment_gateways/domain/use_case/get_coins_use_case.dart';
import 'package:general/src/features/payment_gateways/domain/use_case/redirect_link_use_case.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/buy_coins_bloc/buy_coins_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/fetch_coins/fetch_coins_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/gateway_packages_section.dart';

/// Payment gateways (slug `payment_gateways`): the coin packages of every gateway and the purchase that starts at `coins/buyCoins`.
/// Its packages appear in the wallet's coins tab (the wallet slot the `wallet.coin_section` place); each gateway add-on (Google Play, ...) puts
/// its own handler in `paymentGatewayHandlers`. It has no route of its own: the wallet is the base's screen.
class PaymentGatewaysModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton<BasePaymentRemotelyDataSource>(
      () => PaymentRemotelyDataSource(dioFactory: di<DioFactory>()),
    );
    di.registerLazySingleton<PaymentBaseRepository>(
      () => PaymentRepositoryImp(basePaymentRemotelyDataSource: di()),
    );

    di.registerLazySingleton(() => GetCoinsUseCase(paymentBaseRepository: di()));
    di.registerLazySingleton(() => BuyCoinsUseCase(paymentBaseRepository: di()));
    di.registerLazySingleton(() => RedirectLinkUseCase(paymentBaseRepository: di()));

    di.registerLazySingleton(() => FetchCoinsBloc(getCoinsUseCase: di()));
    di.registerLazySingleton(() => BuyCoinsBloc(
          buyCoinsUseCase: di(),
          redirectLinkUseCase: di(),
        ));

    Places.register('wallet.coin_section', gatewayPackagesSection);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

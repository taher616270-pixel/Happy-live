import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_api.dart';
import 'package:general/src/features/payment_gateways/charge_agency_routes.dart';
import 'package:general/src/features/payment_gateways/charge_agency_config.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:general/src/features/payment_gateways/charge_agency_assets.dart';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/payment_gateways/charge_agency_roles.dart';
import 'package:general/src/core/widgets/image_widget.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/components/web_view/web_view_bridge.dart';

import 'package:general/src/features/payment_gateways/data/remotely_data_source/charge_agency_remote_data_source.dart';
import 'package:general/src/features/payment_gateways/data/repository_imp/charge_agency_repository_imp.dart';
import 'package:general/src/features/payment_gateways/domain/base_repo/charge_agency_base_repo.dart';
import 'package:general/src/features/payment_gateways/domain/use_case/charge_coin_for_users_uc.dart';
import 'package:general/src/features/payment_gateways/domain/use_case/get_agency_charge_info_usecase.dart';
import 'package:general/src/features/payment_gateways/domain/use_case/get_charge_agency_details_usecase.dart';
import 'package:general/src/features/payment_gateways/domain/use_case/get_shipping_agents_full_data_usecase.dart';
import 'package:general/src/features/payment_gateways/domain/use_case/update_agency_charge_info_usecase.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/bloc/manager_charge_coin_for_user/charge_coin_for_user_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/charge_agency_screen.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/open_shipping_agency.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/shipping_agency_profile_section.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/shipping_agent_card_port.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/charge_target_picker.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/details_charge_agency/bloc/manager_get_charge_agency_details/get_charge_agency_details_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/details_charge_agency/view/details_charge_agency_screen.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/host_withdrawel_screen/bloc/get_shipping_agents_full_data_manager/get_shipping_agents_full_data_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/host_withdrawel_screen/view/host_withdrawel_screen.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/info_charge_agency/bloc/manager_get_charge_agency_info/get_charge_agency_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/info_charge_agency/bloc/update_charge_agency_manager/update_charge_agency_bloc.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/info_charge_agency/view/info_charge_agency_screen.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/recharg_coins/view/recharge_coins_screen.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency_top_up.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/features/payment_gateways/charge_agency_salary_gate.dart';

/// The charge-agency door in the profile menu, for the users who run one
/// (user types 3 and 6).
final ProfileMenuEntry chargeAgencyMenuEntry = ProfileMenuEntry(
  id: 'charge_agency',
  order: 50,
  feature: 'payment_gateways',
  titleKey: ChargeAgencyStrings.chargeAgency,
  iconKey: 'payment_gateways.menu.charge_agency',
  spots: const {ProfileMenuSkin('header_art'): ProfileMenuSpot.first},
  iconBuilder: (_) =>
      ImageWidget(image: ChargeAgencyAssets.chargeAgencyIcon, height: 25, width: 25),
  visible: (_) => ChargeAgencyRoles.isShippingAgent,
  onTap: (context) => Navigator.pushNamed(context, ChargeAgencyRoutes.chargeAgencyScreen),
);

/// Charge agency (part of the payment gateways): the agents who sell coins. Its door is a row in the wallet's
/// top-up slot, its agent card goes to the profile cards, and its screens (agent info, details, withdrawal, recharge) are its own routes.
class ChargeAgencyModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    chargeAgenciesShown.listen();
    Places.register('wallet.topup', chargeAgencyTopUp);
    profileMenuEntries.register(chargeAgencyMenuEntry);
    userProfileSections.register(shippingAgencyProfileSection);
    WebViewBridge.command('shipping_agency:', openShippingAgencyFromWeb);
    Places.register('charge.shipping_cards', chargeAgencyAgentCard);
    Places.register('charge.target', chargeAgencyTargetPicker);

    // The shipping-agency side (who sells coins to a user), moved here from the agency feature.
    di.registerLazySingleton<BaseChargeAgencyRemoteDataSource>(
      () => ChargeAgencyRemotelyDataSource(di<DioFactory>()),
    );
    di.registerLazySingleton<AgencyWalletGateway>(() => di<BaseChargeAgencyRemoteDataSource>() as AgencyWalletGateway);
    di.registerLazySingleton<ReceiptUploader>(() => di<BaseChargeAgencyRemoteDataSource>() as ReceiptUploader);
    di.registerLazySingleton<ChargeAgencyBaseRepository>(
      () => ChargeAgencyRepositoryImp(baseAgencyRemotelyDataSource: di()),
    );
    di.registerLazySingleton(() => GetChargeAgencyDetailsUC(repository: di()));
    di.registerLazySingleton(() => GetAgencyInfoUC(repository: di()));
    di.registerLazySingleton(
        () => GetShippingAgentsFullDataUC(repository: di()));
    di.registerLazySingleton(() => ChargeCoinForUserUC(repository: di()));
    di.registerLazySingleton(() => UpdateAgencyInfoUC(repository: di()));
    di.registerLazySingleton(() => GetChargeAgencyDetailsBloc(
          getAgencyDetailsInfoUseCase: di(),
        ));
    di.registerLazySingleton(() => GetChargeAgencyBloc(getAgencyInfoUC: di()));
    di.registerLazySingleton(
        () => UpdateChargeAgencyBloc(updateChargeAgencyUC: di()));
    di.registerLazySingleton(() => GetShippingAgentsFullDataModelBloc(
          getShippingAgentsFullDataModel: di(),
        ));
    di.registerLazySingleton(
        () => ChargeCoinForUserBloc(chargeCoinForUserUC: di()));
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case ChargeAgencyRoutes.infoChargeAgencyScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const InfoChargeAgencyScreen(),
        );

      case ChargeAgencyRoutes.detailsChargeAgency:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const DetailsChargeAgency(),
        );

      case ChargeAgencyRoutes.chargeAgencyScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const ChargeAgencyScreen(),
        );

      case ChargeAgencyRoutes.hostWithdrawel:
        if (!salaryWithdrawalOpen()) return null;
        final param = settings.arguments as CoinsScreenParam;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => HostWithdrawelScreen(param: param),
        );

      case ChargeAgencyRoutes.rechargeCoinsScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const RechargeCoinsScreen(),
        );

      default:
        return null;
    }
  }
}

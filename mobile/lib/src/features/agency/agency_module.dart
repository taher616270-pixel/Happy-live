import 'package:general/src/features/agency/agency_user_fields.dart';
import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/features/agency/agency_stamp.dart';
import 'package:general/src/features/agency/agency_keys.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/features/agency/agency_routes.dart';
import 'package:general/src/features/agency/agency_cache_signals.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/agency_assets.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/withdraw/agency_charge_target_picker.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/agency_profile_section.dart';
import 'package:general/src/features/agency/charge_rates.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_source.dart';
import 'package:general/src/features/agency/domain/use_case/get_charge_rates_use_case.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_bloc.dart';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/components/agency_kit/host_agency_visibility.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/web_view/web_view_bridge.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/domain/use_case/agency_wallet_log_uc.dart';
import 'package:general/src/features/agency/domain/use_case/all_targets_uc.dart';
import 'package:general/src/features/agency/domain/use_case/fetch_agency_ranking_uc.dart';
import 'package:general/src/features/agency/domain/use_case/get_agency_badges_uc.dart';
import 'package:general/src/features/agency/presentation/ranking/agency_ranking_cubit.dart';
import 'package:general/src/features/agency/presentation/ranking/agency_ranking_tab.dart';
import 'package:general/src/features/agency/presentation/badges_sync/get_agency_badges_bloc.dart';
import 'package:general/src/features/agency/domain/use_case/fetch_form_uc.dart';
import 'package:general/src/features/agency/domain/use_case/fetch_more_info_agency.dart';
import 'package:general/src/features/agency/domain/use_case/get_old_agencies.dart';
import 'package:general/src/features/agency/domain/use_case/search_user_agency_uc.dart';
import 'package:general/src/features/agency/domain/use_case/update_host_agency_data_uc.dart';
import 'package:general/src/features/agency/domain/use_case/wallet_log_uc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/agency_wallet_log/agency_wallet_log_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/all_targets/all_targets_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/fetch_agency_admins/fetch_agency_admins_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/fetch_agency_heros/fetch_agency_heros_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/fetch_agency_stars/fetch_agency_stars_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/fetch_more_info_agency/fetch_more_info_agency_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/get_old_agencies/get_old_agencies_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/search_manager/search_user_agency_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/update_host_agency_data/update_host_agency_data_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/wallet_log/wallet_log_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/all_targets_screen/view/all_targets_screen.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/update_agency/view/update_host_agency_screen.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/agency_members_history.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/agency_setting_screen.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/agency_search.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/agency_web_links.dart';
import 'package:general/src/components/agency_kit/agency_kit_routes.dart';

/// The agency door in the profile menu: the agency centre for a host or an
/// agent, the search for an agency for anyone else. Shown while the panel has
/// the host-agency doors open ([HostAgencyVisibility]).
final ProfileMenuEntry agencyMenuEntry = ProfileMenuEntry(
  id: 'agency',
  order: 40,
  feature: 'agencies',
  titleKey: AgencyStrings.agency1,
  titleKeys: const {ProfileMenuSkin('classic'): AgencyStrings.agencyCenter},
  spots: const {ProfileMenuSkin('header_art'): ProfileMenuSpot.first},
  iconBuilder: (_) => ImageWidget(image: AgencyAssets.agencyIcon, height: 25, width: 34),
  iconBuilders: {
    ProfileMenuSkin('header_art'): (_) =>
        ImageWidget(image: AgencyAssets.icMeAgency, height: 25, width: 25),
    ProfileMenuSkin('grid'): (_) => ImageWidget(image: AgencyAssets.icMeAgency, height: 25, width: 25),
    ProfileMenuSkin('chips'): (_) =>
        Icon(Icons.apartment_outlined, color: ColorManager.primary),
  },
  visible: (_) => HostAgencyVisibility.visible,
  onTap: (context) {
    if (AgencyRoles.has(2) || AgencyRoles.has(1)) {
      Navigator.pushNamed(context, AgencyRoutes.newAgencyScreen);
    } else {
      Navigator.pushNamed(context, AgencyRoutes.searchForAgencyScreen);
    }
  },
);

/// Host agencies, shipping agents, agency wallets/targets and the charge +
/// withdrawal flows around them. Owns its own data source and repository —
/// nothing outside `features/agency/` resolves `AgencyBaseRepository`.
class AgencyModule
    with FeatureLifecycleDefaults
    implements FeatureModule, AppConfigAware, HiveBoxOwner {
  @override
  List<String> get hiveBoxes => [AgencyKeys.badgesBox];

  @override
  void registerDependencies(GetIt di) {
    agencySpace.slug; // creates and registers the cache space
    agencyStamp.announce('badges_agency_time', 'agency');
    // The panel's host-agency switch (app-check `host_agency_status`): the doors show from the last answer
    // on a cold start, before the next app-check arrives. Never opened = shut.
    PayloadKeys.listen(
      'host_agency_status',
      (value) {
        final visible = parseValue<bool>(value, false);
        HostAgencyVisibility.set(visible);
        HiveManager().saveData(
            KeysManager.USER_BOX, AgencyKeys.hostVisibleKey, visible);
      },
      restore: () => HostAgencyVisibility.set(HiveManager().getData<bool>(
              KeysManager.USER_BOX, AgencyKeys.hostVisibleKey) ??
          false),
    );
    agencyBadgesStale.listen();
    // Data source + repository (were in initCore's "ALL data sources / ALL
    // repositories" blocks; both are used only by this feature).
    di.registerLazySingleton<BaseAgencyRemoteDataSource>(
      () => AgencyRemotelyDataSource(di()),
    );
    di.registerLazySingleton<AgencyBaseRepository>(
      () => AgencyRepositoryImp(baseAgencyRemotelyDataSource: di()),
    );

    Places.register('ranking.tab', agencyRankingTab);
    profileMenuEntries.register(agencyMenuEntry);
    // the agencies put no tab in the wallet: it holds coins and the user diamonds; a host's dollars and diamonds are in his agency page (owner, 2026-11-14)
    userProfileSections.register(agencyProfileSection);
    ChargeRates.provide(ChargeRatesBlocSource());
    Places.register('charge.target', agencyChargeTargetPicker);

    // The agency pages an H5 page in core's WebViewEvents may open.
    WebViewBridge.command('host_agency:', openHostsAgencyFromWeb);


    di.registerLazySingleton(() => GetChargeRatesUseCase(repository: di()));

    // Use cases
    di.registerLazySingleton(() => SearchUserAgencyUc(di()));
    di.registerLazySingleton(() => GetAgencyBadgesUc(di()));
    di.registerLazySingleton(() => FetchAgencyRankingUC(di()));
    di.registerLazySingleton(() => ShowAgencyUC(repository: di()));
    di.registerLazySingleton(() => ChargeDollarsForUserUC(repository: di()));
    di.registerLazySingleton(() => ChargeToUC(repository: di()));
    di.registerLazySingleton(() => JoinToAgencyUC(repository: di()));
    di.registerLazySingleton(() => MakeUserAdminUC(repository: di()));
    di.registerLazySingleton(() => LeaveAgencyUC(repository: di()));
    di.registerLazySingleton(() => KickOutAgencyUC(repository: di()));
    di.registerLazySingleton(() => InformationAgencyUC(repository: di()));
    di.registerLazySingleton(() => AgencyRequestsActionUC(repository: di()));
    di.registerLazySingleton(() => AgencyRequestsUC(repository: di()));
    di.registerLazySingleton(() => AgencyMemberUC(repository: di()));
    di.registerLazySingleton(() => AgencyHistoryUC(repository: di()));
    di.registerLazySingleton(() => AgencySearchUC(repository: di()));
    di.registerLazySingleton(() => AgencyHostReportUC(repository: di()));
    di.registerLazySingleton(() => AllTargetsUC(repository: di()));
    di.registerLazySingleton(() => WalletLogUC(repository: di()));
    di.registerLazySingleton(() => AgencyWalletLogUC(repository: di()));
    di.registerLazySingleton(() => FetchFormUc(repository: di()));
    di.registerLazySingleton(() => GetOldAgenciesUC(repository: di()));
    di.registerLazySingleton(() => FetchMoreInfoAgencyUC(repository: di()));
    di.registerLazySingleton(() => HostSAgencyDataUC(repository: di()));
    di.registerLazySingleton(() => UpdateHostAgencyDataUc(di()));
    di.registerLazySingleton(() => FetchAgencyAdminsUC(repository: di()));
    di.registerLazySingleton(() => FetchAgencyHerosUC(repository: di()));
    di.registerLazySingleton(() => FetchAgencyStarsUC(repository: di()));
    // The following were misfiled in initPayment() despite depending on
    // AgencyBaseRepository (not PaymentBaseRepository) and living entirely
    // under features/agency/ — moved here so payment's DI extraction doesn't
    // have to take agency's shipping-agent withdrawal flow along with it.
    di.registerLazySingleton(() => GetChargeCoinsHistoryUC(repository: di()));
    di.registerLazySingleton(() => GetGoogleCoinsHistoryUC(repository: di()));

    // Blocs
    di.registerLazySingleton(() => SearchUserAgencyBloc(di()));
    di.registerLazySingleton(() => GetAgencyBadgesBloc(di()));
    di.registerLazySingleton(() => AgencyRankingCubit(di()));
    di.registerLazySingleton(() => ShowAgencyBloc(showAgencymUsecase: di()));
    di.registerLazySingleton(() => JoinToAgenciesBloc(joinToAgencyUC: di()));
    di.registerLazySingleton(
        () => MakeUserAdminBloc(makeUserAdminUseCase: di()));
    di.registerLazySingleton(() => LeaveAgencyBloc(leaveAgencyUC: di()));
    di.registerLazySingleton(() => KickOutAgencyBloc(kickOutAgencyUC: di()));
    di.registerLazySingleton(
        () => InformationAgencyBloc(informationAgencyUC: di()));
    di.registerLazySingleton(
        () => AgencyRequestsActionBloc(agencyRequestsActionUC: di()));
    di.registerLazySingleton(() => AgencyRequestsBloc(agencyRequestsUC: di()));
    di.registerLazySingleton(() => AgencyMemberBloc(agencyMemberUC: di()));
    di.registerLazySingleton(() => AgencyTimeBloc(agencyHistoryUC: di()));
    di.registerLazySingleton(
        () => AgencySearchBloc(agencySearchUC: di(), fetchFormUc: di()));
    di.registerLazySingleton(() => AgencyHostReportBloc(useCase: di()));
    di.registerLazySingleton(() => AllTargetsBloc(di()));
    di.registerLazySingleton(() => WalletLogBloc(di()));
    di.registerLazySingleton(() => AgencyWalletLogBloc(di()));
    di.registerLazySingleton(() => ChargeToBloc(chargeToUseCases: di()));
    di.registerLazySingleton(
        () => ChargeDollarsForUserBloc(chargeDollarsForUserUC: di()));
    di.registerLazySingleton(() => FetchAgencyAdminsBloc(di()));
    di.registerLazySingleton(() => FetchAgencyHerosBloc(di()));
    di.registerLazySingleton(() => FetchAgencyStarsBloc(di()));
    di.registerLazySingleton(() => FetchMoreInfoAgencyBloc(di(), di()));
    di.registerLazySingleton(() => ChargeRatesBloc(getChargeRatesUseCase: di()));
    di.registerLazySingleton(() => GetOldAgenciesBloc(di()));
    di.registerLazySingleton<UpdateHostAgencyDataBloc>(
        () => UpdateHostAgencyDataBloc(di()));
    // Moved from initPayment() alongside the use cases above.
  }

  @override
  Future<void> onAppConfig(AppConfigSnapshot snapshot) async {
    // The panel published newer agency badges: refresh the local catalog.
    if (agencyBadgesStale.value) {
      GetIt.I<GetAgencyBadgesBloc>().add(GetAgencyBadgesEvent());
    }
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      // ── Agency ──
      case AgencyRoutes.agencySearch:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const AgencySearch(),
        );

      case AgencyRoutes.newAgencyScreen:
        final agencyId = settings.arguments as String?;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => AgencyManagerScreen(agencyId: agencyId),
        );

      case AgencyRoutes.searchForAgencyScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const SearchForAgencyScreen(),
        );

      case AgencyRoutes.identitySetting:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const IdentitySetting(),
        );

      case AgencyRoutes.withDrawScreen:
        final isMySalary = settings.arguments as bool? ?? true;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => WithdrawScreen(isMySalary: isMySalary),
        );

      case AgencyKitRoutes.successTransferScreen:
        final param = settings.arguments as SuccessTransferScreenParam;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => SuccessTransferScreen(param: param),
        );

      case AgencyRoutes.joinRequestsScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const JoinRequestsScreen(),
        );

      case AgencyRoutes.updateHostAgencyScreen:
        final parameter = settings.arguments as InformationAgencyEntity;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => UpdateHostAgencyScreen(data: parameter),
        );

      case AgencyRoutes.agencySettingScreen:
        final initialIndex = settings.arguments as int?;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => AgencySettingScreen(initialIndex: initialIndex),
        );

      case AgencyRoutes.agencyMembersHistoryScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const AgencyMembersHistoryScreen(),
        );

      case AgencyRoutes.allTargets:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const AllTargetsScreen(),
        );

      case AgencyRoutes.herosScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const HerosScreen(),
        );

      case AgencyRoutes.starsScreen:
        final agencyId = settings.arguments as String? ?? '';
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => StarsScreen(agencyId: agencyId),
        );

      case AgencyRoutes.adminsScreen:
        final agencyId = settings.arguments as String;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => AdminsScreen(agencyId: agencyId),
        );


      default:
        return null;
    }
  }
}

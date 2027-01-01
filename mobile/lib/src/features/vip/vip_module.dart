import 'package:general/src/features/vip/vip_stamp.dart';
import 'package:general/src/features/vip/vip_routes.dart';
import 'package:general/src/features/vip/vip_look.dart';
import 'package:general/src/features/vip/vip_identity_mark.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';
import 'package:general/src/core/widgets/identity/identity_directory.dart';

import 'package:general/src/core/index.dart' show ApiClient;
import 'package:general/src/features/vip/vip_parameters.dart';
import 'package:general/src/features/vip/vip_strings.dart';
import 'package:general/src/features/vip/vip_assets.dart';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/vip/presentation/view/components/vip_badge.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/vip/vip_upsell.dart';
import 'package:general/src/core/constants/extensions.dart';
import 'package:general/src/core/widgets/image_widget.dart';

import 'package:general/src/features/vip/data/vip_remotely_data_source/vip_remotely_data_source.dart';
import 'package:general/src/features/vip/data/vip_repository_imp/vip_repository_imp.dart';
import 'package:general/src/features/vip/domain/repository/vip_base_repository.dart';
import 'package:general/src/features/vip/domain/use_case/buy_vip_use_case.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_center_use_case.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_theme_settings_uc.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_user_bag_uc.dart';
import 'package:general/src/features/vip/domain/use_case/send_vip_uc.dart';
import 'package:general/src/features/vip/domain/use_case/use_vip.dart';
import 'package:general/src/features/vip/presentation/bloc/buy_vip/buy_vip_bloc.dart';
import 'package:general/src/features/vip/presentation/bloc/vip_center/vip_center_bloc.dart';
import 'package:general/src/features/vip/presentation/bloc/vip_center/vip_center_event.dart';
import 'package:general/src/features/vip/presentation/bloc/vip_theme_settings/get_vip_theme_settings_bloc.dart';
import 'package:general/src/features/vip/presentation/center/vip_bag_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_api.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_cubit.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_settings_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';

/// A tapped 'vips' push opens the VIP screen.
final vipPushRoute = NotificationRoute(
  id: 'vips',
  feature: 'vip',
  open: (nav, _) => nav.pushNamed(VipRoutes.vipScreen),
);

/// Id of the VIP row in the profile menu.
const String vipMenuEntryId = 'vip';

/// The VIP row of the profile menu: a tile of the grid, and it opens the VIP page.
final ProfileMenuEntry vipMenuEntry = ProfileMenuEntry(
  id: vipMenuEntryId,
  order: 2,
  feature: 'vip',
  titleKey: VipStrings.vip,
  iconKey: 'vip.menu.icon',
  spots: const {ProfileMenuSkin('classic'): ProfileMenuSpot.after('wallet')},
  iconBuilder: (_) =>
      ImageWidget(height: 34, width: 34, image: VipAssets.vip),
  iconBuilders: {
    ProfileMenuSkin('header_art'): (_) =>
        ImageWidget(height: 40, width: 40, image: VipAssets.vip),
    ProfileMenuSkin('grid'): (_) =>
        ImageWidget(height: 40, width: 40, image: VipAssets.vip),
  },
  onTap: (context) => Navigator.pushNamed(context, VipRoutes.vipScreen),
);

class VipModule implements FeatureModule, AppConfigAware {
  @override
  void registerDependencies(GetIt di) {
    vipStamp.announce('extra_time', 'vip');
    notificationRoutes.register(vipPushRoute);
    profileMenuEntries.register(vipMenuEntry);
    identityMarks.register(vipIdentityMarkEntry);
    identityDataSources.register(vipIdentityDataSource((ids) => vipIdentityFetch(ids, api: di.isRegistered<ApiClient>() ? di<ApiClient>() : null)));
    Places.register('vip.badge', vipBadgeEntry);
    Places.register(
      'vip.open',
      PlaceEntry(id: 'vip', feature: 'vip', data: {
        'call': (Map<String, Object?> args) async {
          (args['context'] as BuildContext).pushNamedRoute(VipRoutes.vipScreen);
          return const <String, Object?>{'ok': true};
        },
      }),
    );
    registerVipLook();
    registerVipNameLook();
    registerVipCapabilities();

    di.registerLazySingleton<BaseVipRemotelyDataSource>(
      () => VipRemotelyDataSource(dioFactory: di()),
    );
    di.registerLazySingleton<VipBaseRepository>(
      () => VipRepositoryImp(baseVipRemotelyDataSource: di()),
    );

    di.registerLazySingleton(() => UseVipUseCase(vipBaseRepository: di()));
    di.registerLazySingleton(() => SendVipUc(vipBaseRepository: di()));
    di.registerLazySingleton(() => GetVipUserBagUc(vipBaseRepository: di()));
    di.registerLazySingleton(() => GetVipThemeSettingsUc(di()));
    di.registerLazySingleton(
        () => GetVipCenterUseCase(vipBaseRepository: di()));
    di.registerLazySingleton(() => BuyVipUseCase(vipBaseRepository: di()));

    di.registerLazySingleton(() => BuyVipBloc(buyVipUseCase: di()));
    di.registerLazySingleton(() => VipCenterBloc(
          useVipUseCase: di(),
          fetchVipCenterUseCase: di(),
          sendVips: di(),
          getVipMyBag: di(),
        ));
    di.registerLazySingleton(() => GetVipThemeSettingsBloc(di()));
    di.registerLazySingleton<VipCenterApi>(() => DioVipCenterApi(di()));
    di.registerLazySingleton(() => VipCenterCubit(di()));

    // "You have to buy VIP 3": the store opens on that level's tab.
    VipUpsell.provide((context, level) {
      context.pushNamedRoute(
        VipRoutes.storeScreen,
        arguments: NavigateVipParameter(vip: level),
      );
    });
  }

  @override
  Future<void> onAppConfig(AppConfigSnapshot snapshot) async {
    // Extras = the OVip catalog (the server bumps extra_updated_at from
    // OVipObserver); VipCenterBloc stamps TypesCache.extra on success.
    if (snapshot.refreshes('extras')) {
      GetIt.instance<VipCenterBloc>().add(const GetVipCenterEvent(isLoading: false));
    }
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case VipRoutes.vipScreen:
        return MaterialPageRoute(settings: settings, builder: (_) => const VipCenterScreen());
      case VipRoutes.settingsScreen:
        return MaterialPageRoute(settings: settings, builder: (_) => const VipSettingsScreen());
      case VipRoutes.bagScreen:
        return MaterialPageRoute(settings: settings, builder: (_) => const VipBagScreen());
      case VipRoutes.storeScreen:
        final param = settings.arguments as NavigateVipParameter?;
        return MaterialPageRoute(settings: settings, builder: (_) => VipStoreScreen(parameter: param));
      default:
        return null;
    }
  }
}

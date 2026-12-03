import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/features/banners/banners_routes.dart';

import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/data/data_source/banners_remote_data_source.dart';
import 'package:general/src/features/banners/data/repo_imp/banners_repo_imp.dart';
import 'package:general/src/features/banners/domain/base_repo/banners_base_repository.dart';
import 'package:general/src/features/banners/domain/use_case/get_banner_usecase.dart';
import 'package:general/src/features/banners/domain/use_case/get_carousel_uc.dart';
import 'package:general/src/features/banners/presentation/banner/banner_bloc/banner_bloc.dart';
import 'package:general/src/features/banners/presentation/banner/view/banner_screen.dart';
import 'package:general/src/features/banners/presentation/carousel/banner_placements_bridge.dart';
import 'package:general/src/features/banners/presentation/carousel/bloc/get_carousel_bloc.dart';
import 'package:general/src/features/banners/presentation/carousel/carousel_style.dart';

/// App-switch slug of the banners and splash feature (the server's `banners_splash`).
const String bannersFeature = 'banners_splash';

/// Banners and splash (slug `banners_splash`): the opening banner screen and the strip of banners a list page draws. Closing the app switch removes the opening screen and its route.
class BannersModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    AssetCacheManager.permanentPrefixes.add('banners/');
    di.registerLazySingleton<BannersRemoteDataSource>(
      () => BannersRemoteDataSourceImp(di<DioFactory>()),
    );
    di.registerLazySingleton<BannersBaseRepository>(
      () => BannersRepositoryImp(di()),
    );

    di.registerLazySingleton(() => GetBannerUseCase(di()));
    di.registerLazySingleton(() => GetCarouselUc(di()));

    di.registerLazySingleton(() => BannerBloc(getBannerUseCase: di()));
    di.registerLazySingleton(() => GetCarouselBloc(getCarouselUc: di()));

    BannerPlacementsBridge(() => di<GetCarouselBloc>()).provide(bannersFeature);

    // the looks of the strip (the ids `slots.theme_looks` of this feature declares); the strip draws `classic` when no look is chosen
    lookRegistry.register(const LookRegistration<CarouselStyle>(point: CarouselStyle.point, look: 'classic', value: CarouselStyle.base));
    lookRegistry.register(const LookRegistration<CarouselStyle>(point: CarouselStyle.point, look: 'compact', value: CarouselStyle.compact));

    openingScreens.register(OpeningScreen(
      id: 'banner',
      order: 10,
      feature: bannersFeature,
      route: BannersRoutes.bannerScreen,
      prepare: () => di<BannerBloc>().fetch(),
      hasContent: () => di<BannerBloc>().state.bannerEntity != null,
    ));
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    if (!AppFeatures.isEnabled(bannersFeature)) return null;
    switch (settings.name) {
      case BannersRoutes.bannerScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const BannerScreen(),
        );
    }
    return null;
  }
}

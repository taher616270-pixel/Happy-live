import 'package:general/src/features/profile/user_profile_parameter.dart';
import 'package:general/src/core/base/menu_places.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/features/profile/profile_default_cover.dart';
import 'package:general/src/features/profile/profile_me_looks.dart';
import 'package:general/src/features/profile/profile_places.dart';
import 'package:general/src/features/profile/social/social_refresh.dart';
import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/features/ui_theme/theme_screens.dart';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/public_id.dart';
import 'package:general/src/features/profile/personal_data/personal_data_setup.dart';
import 'package:general/src/features/profile/social/social_setup.dart';
import 'package:general/src/features/profile/uid/uid_places.dart';
import 'package:general/src/core/model/my_data_model.dart';
import 'package:general/src/features/profile/data/profile_remotely_data_source/profile_remotely_data_source.dart';
import 'package:general/src/features/profile/data/profile_repository_imp/profile_repository_imp.dart';
import 'package:general/src/features/profile/domain/profile_base_repository/profile_base_repository.dart';
import 'package:general/src/features/profile/domain/profile_use_case/replace_cover_image_uc.dart';
import 'package:general/src/features/profile/domain/profile_use_case/add_info_uc.dart';
import 'package:general/src/features/profile/first_info/first_info_setup.dart';
import 'package:general/src/features/profile/presentation/profile/view/page/edit_info_screen/bloc/edit_information/edit_information_bloc.dart';
import 'package:general/src/features/profile/presentation/profile/view/page/edit_info_screen/edit_profile_screen.dart';
import 'package:general/src/features/profile/profile_deep_link_handler.dart';
import 'package:general/src/features/profile/presentation/visitor_profile/screens/visitor_profile_page.dart';
import 'package:general/src/features/profile/edit_profile_parameter.dart';
import 'package:general/src/features/profile/profile_routes.dart';

/// Profile: my/other user data, the date of birth and country (`personal_data/`), the public number named UID
/// (`uid/`), follow, friends and visitors (`social/`), badges and medals, levels, the gold-coin store, and the
/// coin/diamond wallet pages. Those three are folders of this feature, not features of their own.
///
/// Cross-feature edges, each pre-existing and kept as-is:
/// * `first_info/` is the "tell us about yourself" screen: the profile names what a new person still lacks (the server side, FirstInfo) and
///   fills the base's `first_info.screen` place with the form that asks for it.
/// * `ProfileRoutes.userProfile` renders the visitor-profile page for every
///   look; the looks are alternate skins over these same blocs, not features
///   of their own, so they keep importing `profile/presentation/...` directly.
/// * `Routes.coinsLogScreen` sat in the same router block but renders the
///   wallet feature's `CoinsLogScreen`; `WalletModule` answers it.
class ProfileModule with FeatureLifecycleDefaults implements FeatureModule, DeepLinkProvider, LanguageAware {
  @override
  void registerDependencies(GetIt di) {
    EndPoints.myDataQuery['show_counter'] = 'true';
    // The per-user unread counters ride the shared socket.
    ProfileDefaultCover.listen();
    Places.register(menuPagePlace, profilePageEntry);
    registerProfileMeLooks();
    registerSocialRefresh((listener) => PushKinds.foregroundListeners
      ..removeWhere((l) => l == listener)
      ..add(listener));
    Places.register(userEditPlace, userEditEntry);
    Places.register('user.open', userOpenEntry);
    Places.register('profile.complete_info', profileCompleteInfoEntry);
    Places.register('profile.stats_row', profileStatsRowEntry);
    di.registerLazySingleton<BaseProfileRemotelyDataSource>(
      () => ProfileRemotelyDataSource(dioFactory: di()),
    );
    di.registerLazySingleton<ProfileBaseRepository>(
      () => ProfileRepositoryImp(remotelyDataSource: di()),
    );

    di.registerLazySingleton(() => ReplaceCoverImageUseCase(repo: di()));
    di.registerLazySingleton(() => ProfileAddInfoUc(di()));

    di.registerLazySingleton<EditInformationBloc>(
      () => EditInformationBloc(
        addInfoUc: di(),
        replaceCoverImageUseCase: di(),
      ),
    );

    registerFirstInfoDependencies(di);
    registerPersonalDataDependencies(di);
    Places.register(publicIdPlace, userUidEntry);
    registerSocialDependencies(di);
  }

  @override
  Future<void> onAppStart() => startPersonalData();

  @override
  Future<void> onLanguageChanged(String languageCode) => reloadPersonalDataOnLanguage();

  @override
  List<DeepLinkHandler> get deepLinkHandlers =>
      const [ProfileDeepLinkHandler()];

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case ProfileRoutes.profileScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => buildProfileScreen(),
        );

      case ProfileRoutes.userProfile:
        final userProfileParameter =
            settings.arguments as UserProfileParameter?;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => VisitorProfilePage(
            userId: userProfileParameter?.userId,
            userData: userProfileParameter?.userData,
          ),
        );

      case ProfileRoutes.editProfile:
        final dataModel =
            (settings.arguments as MyDataModel?) ?? MyDataModel.getInstance();
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => EditProfileScreen(data: dataModel),
        );

      case ProfileRoutes.editProfileNameOrBio:
        final parameter = settings.arguments as EditProfileParameter;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => EditInfoScreen(params: parameter),
        );

      case ProfileRoutes.addMultiPicture:
        final param = settings.arguments as bool?;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => AddMultiPicture(isInProfile: param),
        );

      default:
        return generatePersonalDataRoute(settings) ?? generateSocialRoute(settings);
    }
  }
}

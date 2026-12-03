import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/notification_settings/notification_settings_screen.dart';
import 'package:general/src/core/routes/routes.dart';

import 'package:general/src/features/setting/data/data_source/remote_data_source.dart';
import 'package:general/src/features/setting/data/repo_imp/settings_repo_imp.dart';
import 'package:general/src/features/setting/domain/base_repo/settings_base_repository.dart';
import 'package:general/src/features/setting/domain/use_case/delete_account_reasons_uc.dart';
import 'package:general/src/features/setting/domain/use_case/delete_account_uc.dart';
import 'package:general/src/features/setting/domain/use_case/log_out_uc.dart';
import 'package:general/src/features/setting/presentation/about_us/view/about_us_page.dart';
import 'package:general/src/features/setting/presentation/account_setting/view/account_setting_page.dart';
import 'package:general/src/features/setting/presentation/delete_account/bloc/delete_account_bloc.dart';
import 'package:general/src/features/setting/presentation/delete_account/view/delete_account_page.dart';
import 'package:general/src/features/setting/presentation/languages/bloc/language_bloc.dart';
import 'package:general/src/core/ui/kit_library_screen.dart';
import 'package:general/src/features/setting/presentation/appearance/appearance_screen.dart';
import 'package:general/src/features/setting/presentation/languages/view/language_screen.dart';
import 'package:general/src/features/setting/presentation/settings_screen.dart';
import 'package:general/src/features/setting/presentation/switch_account_view/bloc/log_out_bloc/log_out_bloc.dart';

/// Setting: account settings (the page; the sign-in rows on it are the login features' own entries), delete account,
/// language, the privacy toggle, log out, and the app/about screens.
///
/// This module owns several registrations. Every one of them lives under `features/setting/` and
/// reads `SettingsBaseRepository`:
/// * from `initAuth()`: `LogOutUseCase`, `LogOutBloc`.
/// * from `initCore()`: `LanguageBloc`, whose only consumer is this feature's
///   own `LanguageScreen`, plus the setting data source + repository.
///
/// `BaseRemoteDataSource` / `RemoteDataSource` keep their very generic names
/// but are setting's own: they live in `setting/data/data_source/` and
/// `SettingsRepositoryImp` is their only consumer.
class SettingModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton<BaseRemoteDataSource>(
      () => RemoteDataSource(dioFactory: di()),
    );
    di.registerLazySingleton<SettingsBaseRepository>(
      () => SettingsRepositoryImp(baseRemoteDataSource: di()),
    );

    // Use cases
    di.registerLazySingleton(() => DeleteAccountUc(di()));
    di.registerLazySingleton(() => DeleteAccountReasonsUc(di()));
    di.registerLazySingleton(() => LogOutUseCase(baseRepository: di()));

    // Blocs
    di.registerLazySingleton<LanguageBloc>(() => LanguageBloc());
    di.registerLazySingleton(() => LogOutBloc(logOutUseCase: di()));
    di.registerLazySingleton<DeleteAccountBloc>(() => DeleteAccountBloc(
          deleteAccountUc: di(),
          deleteAccountReasonsUc: di(),
        ));
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case Routes.settingsScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const SettingsScreen(),
        );

      case Routes.notificationSettings:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const NotificationSettingsScreen(),
        );

      case Routes.languageScreen:
        final isAfterSplash = settings.arguments as bool;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => LanguageScreen(isAfterSplash: isAfterSplash),
        );

      case Routes.appearance:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const AppearanceScreen(),
        );

      case Routes.kitLibrary:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const KitLibraryScreen(),
        );

      case Routes.accountSettingPage:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const AccountSettingPage(),
        );

      case Routes.deleteAccountPage:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const DeleteAccountPage(),
        );

      case Routes.aboutUsPage:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const AboutUsPage(),
        );

      default:
        return null;
    }
  }
}

import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/home_screen.dart';
import 'package:general/src/core/base/join_timeline_switch.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/core/base/ban_notice.dart';
import 'package:general/src/core/base/session_end_notice.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';

import 'package:general/src/features/ui_theme/theme_screens.dart';
import 'package:general/src/features/auth/data/data_source/base_auth_remote_data_source.dart';
import 'package:general/src/features/auth/data/repository_imp/repository_imp.dart';
import 'package:general/src/features/auth/domain/repository/base_auth_repository.dart';
import 'package:general/src/features/auth/data/data_source/email_auth_remote_data_source.dart';
import 'package:general/src/features/auth/data/repository_imp/email_auth_repository_imp.dart';
import 'package:general/src/features/auth/domain/repository/email_auth_repository.dart';
import 'package:general/src/features/auth/domain/use_cases/email_auth_use_cases.dart';
import 'package:general/src/features/auth/presentation/email/bloc/email_auth_bloc.dart';
import 'package:general/src/features/auth/presentation/email/view/email_forgot_page.dart';
import 'package:general/src/features/auth/presentation/email/view/email_login_page.dart';
import 'package:general/src/features/auth/presentation/email/view/email_register_page.dart';
import 'package:general/src/features/auth/presentation/email/view/email_reset_page.dart';
import 'package:general/src/features/auth/presentation/email/view/email_verify_page.dart';
import 'package:general/src/features/auth/presentation/guest_help/legal_documents.dart';
import 'package:general/src/features/auth/domain/use_cases/config_app_uc.dart';
import 'package:general/src/features/auth/domain/use_cases/fetch_colors_uc.dart';
import 'package:general/src/features/auth/domain/use_cases/app_settings_uc.dart';
import 'package:general/src/features/auth/presentation/banned/banned_screen.dart';
import 'package:general/src/features/auth/presentation/refresh/refresh_screen.dart';
import 'package:general/src/features/auth/presentation/splash/bloc/splash_bloc.dart';
import 'package:general/src/features/auth/presentation/splash/colors_bloc/colors_bloc.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';
import 'package:general/src/features/auth/presentation/splash/app_settings_bloc/app_settings_bloc.dart';
import 'package:general/src/features/auth/presentation/splash/view/splash_page.dart';

/// Auth: sign-in/up, password recovery, plus the splash-time
/// configuration blocs (config app, colors, app settings) that all read
/// through the auth repository.
///
/// Cross-feature edges, each deliberate:
/// * `Routes.login` / `Routes.welcome` render whichever pages the active theme
///   asks for — one `currentTheme` lookup, no per-variant conditionals here.
class AuthModule implements FeatureModule, PushKindOwner {
  @override
  List<PushKind> get pushKinds => [BanPush.pushKind];

  @override
  void registerDependencies(GetIt di) {
    JoinTimelineSwitch.register();
    HomeScreenSetting.register();
    di.registerLazySingleton<BaseAuthenticationRemoteDataSource>(
      () => AuthenticationRemoteDataSourceImp(dio: di<DioFactory>()),
    );
    di.registerLazySingleton<BaseAuthenticationRepository>(
      () =>
          AuthenticationRepositoryImp(di<BaseAuthenticationRemoteDataSource>()),
    );

    // Email and password: the base's way in.
    di.registerLazySingleton<EmailAuthRemoteDataSource>(
      () => EmailAuthRemoteDataSourceImp(dio: di<DioFactory>()),
    );
    di.registerLazySingleton<EmailAuthRepository>(
      () => EmailAuthRepositoryImp(di<EmailAuthRemoteDataSource>()),
    );
    di.registerLazySingleton(() => EmailLoginUC(di()));
    di.registerLazySingleton(() => EmailRegisterUC(di()));
    di.registerLazySingleton(() => EmailVerifyUC(di()));
    di.registerLazySingleton(() => EmailForgotUC(di()));
    di.registerLazySingleton(() => EmailResetUC(di()));
    di.registerLazySingleton(() => EmailRestoreUC(di()));
    di.registerFactory<EmailAuthBloc>(() => EmailAuthBloc(
          loginUC: di(),
          registerUC: di(),
          verifyUC: di(),
          forgotUC: di(),
          resetUC: di(),
          restoreUC: di(),
        ));

    // Use cases
    di.registerLazySingleton(() => FetchColorsUc(di()));
    di.registerLazySingleton(() => GetConfigAppUseCase(repo: di()));
    di.registerLazySingleton(() => AppSettingsUc(di()));

    // Blocs
    di.registerFactory<SplashBloc>(() => SplashBloc());
    di.registerLazySingleton(() => ConfigAppBloc(configAppUseCase: di()));
    di.registerLazySingleton(() => ColorsBloc(di()));
    di.registerLazySingleton(() => AppSettingsBloc(di()));
    // The signed-in user's data asks for the app settings (`/config/settings`) once it has loaded: `app.settings` op `fetch`.
    Places.register(
      'app.settings',
      PlaceEntry(id: 'auth', data: {
        'call': (Map<String, Object?> args) async {
          if (args['op'] == 'fetch') di<AppSettingsBloc>().add(const FetchAppSettings());
          return const <String, Object?>{'ok': true};
        },
      }),
    );
  }

  /// One bloc per email screen: nothing from a screen (and no password) is
  /// left in a bloc another screen could read.
  Route<dynamic> _emailRoute(
          RouteSettings settings, WidgetBuilder builder) =>
      MaterialPageRoute(
        settings: settings,
        builder: (context) => BlocProvider<EmailAuthBloc>(
          create: (_) => di<EmailAuthBloc>(),
          child: Builder(builder: builder),
        ),
      );

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case Routes.splash:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => MultiBlocProvider(
            providers: [
              BlocProvider.value(value: di<SplashBloc>()),
              BlocProvider.value(value: di<ConfigAppBloc>()),
              BlocProvider.value(value: di<ColorsBloc>()),
            ],
            child: const SplashPage(),
          ),
        );


      case Routes.emailLogin:
        return _emailRoute(settings, (_) => const EmailLoginPage());

      case Routes.emailRegister:
        return _emailRoute(settings, (_) => const EmailRegisterPage());

      case Routes.emailVerify:
        final verifyArgs = settings.arguments as EmailVerifyArgs;
        return _emailRoute(settings, (_) => EmailVerifyPage(args: verifyArgs));

      case Routes.emailForgot:
        return _emailRoute(settings, (_) => const EmailForgotPage());

      case Routes.emailReset:
        final resetEmail = settings.arguments as String;
        return _emailRoute(settings, (_) => EmailResetPage(email: resetEmail));

      case Routes.legalTerms:
        return MaterialPageRoute(
            settings: settings,
            builder: (_) => const LegalPage(kind: LegalKind.terms));

      // One privacy text for every entry (sign-in footer, settings, the phone sign-in link).
      case Routes.privacy:
      case Routes.legalPrivacy:
        return MaterialPageRoute(
            settings: settings,
            builder: (_) => const LegalPage(kind: LegalKind.privacy));

      case Routes.welcome:
        final notice = SessionEndNotice.from(settings.arguments);
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => buildWelcomeScreen(notice),
        );

      case Routes.banned:
        final notice = settings.arguments;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => BannedScreen(
            notice: notice is BanNotice ? notice : const BanNotice(),
          ),
        );

      case Routes.refreshScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const RefreshScreen(),
        );

      default:
        return null;
    }
  }
}

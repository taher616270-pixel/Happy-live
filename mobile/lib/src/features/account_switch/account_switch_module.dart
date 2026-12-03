import 'package:general/src/features/account_switch/account_switch_routes.dart';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart' show Methods;
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/features/account_switch/account_switch_slots.dart';
import 'package:general/src/features/account_switch/data/account_tokens.dart';
import 'package:general/src/features/account_switch/data/data_source/account_switch_remote_data_source.dart';
import 'package:general/src/features/account_switch/data/repo_imp/account_switch_repo_imp.dart';
import 'package:general/src/features/account_switch/domain/base_repo/account_switch_base_repository.dart';
import 'package:general/src/features/account_switch/domain/use_case/account_switch_uc.dart';
import 'package:general/src/features/account_switch/presentation/bloc/switch_accounts_bloc.dart';
import 'package:general/src/features/account_switch/presentation/view/switch_accounts_page.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

/// Account switching (slug `account_switch`): the list of linked accounts, "add
/// account" and the switch itself. Accounts are linked only by adding one with
/// its own token (backend#149). Closing the app switch removes the route.
class AccountSwitchModule with FeatureLifecycleDefaults implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton<AccountSwitchRemoteDataSource>(
      () => AccountSwitchRemoteDataSourceImp(dioFactory: di()),
    );
    di.registerLazySingleton<AccountSwitchBaseRepository>(
      () => AccountSwitchRepositoryImp(remoteDataSource: di()),
    );

    di.registerLazySingleton(() => GetMyAccountsUC(baseRepository: di()));
    di.registerLazySingleton(() => AddAccountUC(baseRepository: di()));
    di.registerLazySingleton(() => SwitchAccountUC(baseRepository: di()));

    di.registerLazySingleton(() => SwitchAccountsBloc(
          getMyAccountsUC: di(),
          addAccountUC: di(),
          switchAccountUC: di(),
        ));

    profileHeaderActions.register(accountSwitchHeaderAction);
    settingsEntries.register(accountSwitchSettingsEntry);
  }

  /// The tokens an older build kept in plain Hive move to the Keystore once.
  @override
  Future<void> onAppStart() => AccountTokens.migrateFromHiveIfNeeded();

  /// Every sign-in (and switch) remembers its token, so the account can be
  /// switched back to. The primary token is saved before the session is announced.
  @override
  Future<void> onSessionStarted(String accountId) =>
      AccountTokens.save(accountId: accountId, token: Methods.getUserToken());

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    if (!AppFeatures.isEnabled(accountSwitchFeature)) return null;
    switch (settings.name) {
      case AccountSwitchRoutes.page:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => BlocProvider(
            create: (_) =>
                di<SwitchAccountsBloc>()..add(const FetchMyAccountsEvent()),
            child: const SwitchAccountsPage(),
          ),
        );
    }
    return null;
  }
}

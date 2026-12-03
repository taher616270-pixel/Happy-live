import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/features/user_search/data/data_source/user_search_remote_data_source.dart';
import 'package:general/src/features/user_search/data/repository_imp/user_search_repository_imp.dart';
import 'package:general/src/features/user_search/domain/use_case/search_use_case.dart';
import 'package:general/src/features/user_search/domain/repository/user_search_repository.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_bloc.dart';
import 'package:general/src/features/user_search/presentation/search_screen/view/search_screen.dart';

class UserSearchModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton<UserSearchRemoteDataSource>(
      () => UserSearchRemoteDataSourceImp(di<DioFactory>()),
    );
    di.registerLazySingleton<UserSearchRepository>(
      () => UserSearchRepositoryImp(di()),
    );

    // Use cases
    di.registerLazySingleton(() => SearchUseCase(di()));

    // Blocs
    di.registerLazySingleton(() => SearchBloc(searchUseCase: di()));
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case Routes.searchScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const SearchScreen(),
        );

      default:
        return null;
    }
  }
}

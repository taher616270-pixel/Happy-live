import 'package:general/src/features/moment/moment_routes.dart';
import 'package:flutter/material.dart';
import 'package:general/src/features/moment/moment_config.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/network/dio_factory.dart';

import 'package:general/src/features/moment/moment_deep_link_handler.dart';
import 'package:general/src/features/moment/presentation/moment_nav_tab.dart';
import 'package:general/src/features/moment/presentation/profile_moments_tab.dart';
import 'package:general/src/features/moment/data/data_source/base_moment_remote_data_source.dart';
import 'package:general/src/features/moment/data/moment_feed_source.dart';
import 'package:general/src/features/moment/data/repository_imp/repository_imp.dart';
import 'package:general/src/features/moment/domain/entities/moment_params.dart';
import 'package:general/src/features/moment/domain/repository/base_moment_repository.dart';
import 'package:general/src/features/moment/domain/usecases/add_moment_comment_use_case.dart';
import 'package:general/src/features/moment/domain/usecases/add_moment_use_case.dart';
import 'package:general/src/features/moment/domain/usecases/delete_moment_comment_use_case.dart';
import 'package:general/src/features/moment/domain/usecases/delete_moment_use_case.dart';
import 'package:general/src/features/moment/domain/usecases/fetch_moment_comment_use_case.dart';
import 'package:general/src/features/moment/domain/usecases/fetch_moment_gift_use_case.dart';
import 'package:general/src/features/moment/domain/usecases/fetch_moment_use_case.dart';
import 'package:general/src/features/moment/domain/usecases/get_moment_likes_uc.dart';
import 'package:general/src/features/moment/domain/usecases/like_moment_use_case.dart';
import 'package:general/src/features/moment/domain/usecases/report_moment_uc.dart';
import 'package:general/src/features/moment/domain/usecases/send_gift_moment_us.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_bloc/moment_bloc.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_comment_bloc/moment_comment_bloc.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_gift_bloc/moment_gift_bloc.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_likes_bloc/moment_likes_bloc_bloc.dart';
import 'package:general/src/features/moment/presentation/view/component/gift_list/gift_rank_screen.dart';
import 'package:general/src/features/moment/presentation/view/component/moment_content/moment_content_screen.dart';

class MomentModule implements FeatureModule, DeepLinkProvider {
  @override
  void registerDependencies(GetIt di) {
    momentEnabled.listen();
    di.registerLazySingleton<BaseMomentRemoteDataSource>(
      () => MomentRemoteDataSourceImp(di<DioFactory>()),
    );
    di.registerLazySingleton<BaseMomentRepository>(
      () => MomentRepositoryImp(di()),
    );

    // Use cases
    di.registerLazySingleton(
        () => FetchMomentUseCase(baseMomentRepository: di()));
    di.registerLazySingleton(
        () => AddMomentUseCase(baseMomentRepository: di()));
    di.registerLazySingleton(
        () => DeleteMomentUseCase(baseMomentRepository: di()));
    di.registerLazySingleton(
        () => LikeMomentUseCase(baseMomentRepository: di()));
    di.registerLazySingleton(() => ReportMomentUC(baseRepositoryMoment: di()));
    di.registerLazySingleton(
        () => AddMomentCommentUseCase(baseMomentRepository: di()));
    di.registerLazySingleton(
        () => DeleteMomentCommentUseCase(baseMomentRepository: di()));
    di.registerLazySingleton(
        () => FetchMomentCommentUseCase(baseMomentRepository: di()));
    di.registerLazySingleton(
        () => GetMomentLikeUseCase(baseMomentRepository: di()));
    di.registerLazySingleton(
        () => FetchMomentGiftUseCase(baseMomentRepository: di()));
    di.registerLazySingleton(
        () => SendGiftMomentUsGiftUC(baseMomentRepository: di()));

    // Blocs
    di.registerLazySingleton(() => MomentFeedSource(di<DioFactory>()));
    di.registerLazySingleton(() => MomentBloc(
          feedSource: di(),
          fetchMomentUseCase: di(),
          addMomentUseCase: di(),
          deleteMomentUseCase: di(),
          likeMomentUseCase: di(),
          reportMomentUC: di(),
        ));
    di.registerLazySingleton(() => MomentCommentBloc(
          addMomentCommentUseCase: di(),
          deleteMomentCommentUseCase: di(),
          fetchMomentCommentUseCase: di(),
        ));
    di.registerLazySingleton(
        () => GetMomentLikesBloc(getMomentLikeUseCase: di()));
    di.registerLazySingleton(() => MomentGiftBloc(fetchMomentUseCase: di()));

    navTabs.register(momentNavTab);
    userProfileSections.register(momentProfileSection);
  }

  @override
  List<DeepLinkHandler> get deepLinkHandlers =>
      const [MomentDeepLinkHandler()];

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case MomentRoutes.content:
        final param = settings.arguments as MomentContentParameter;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => MomentContentScreen(
            currentMoment: param.currentMoment,
            type: param.type,
            momentBloc: param.momentBloc,
            currentMomentIndex: param.currentMomentIndex,
            momentId: param.momentId,
          ),
        );

      case MomentRoutes.giftRank:
        final parameter = settings.arguments as GiftRankArguments;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => GiftRankScreen(args: parameter),
        );

      default:
        return null;
    }
  }
}

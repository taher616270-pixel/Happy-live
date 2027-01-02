import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/family/data/model/family_rank_model.dart';
import 'package:general/src/features/family/family_slots.dart';
import 'package:general/src/features/family/family_identity_card.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';
import 'package:general/src/features/family/family_notification_routes.dart';

import 'package:general/src/features/family/data/data_source/base_family_remote_data_source.dart';
import 'package:general/src/features/family/data/repository_imp/repository_imp.dart';
import 'package:general/src/features/family/domain/entities/family_params.dart';
import 'package:general/src/features/family/domain/repository/base_family_repository.dart';
import 'package:general/src/features/family/domain/use_case/change_family_user_type_use_case.dart';
import 'package:general/src/features/family/domain/use_case/create_family_use_case.dart';
import 'package:general/src/features/family/domain/use_case/delete_family_use_case.dart';
import 'package:general/src/features/family/domain/use_case/edit_family_use_case.dart';
import 'package:general/src/features/family/domain/use_case/exit_family_use_case.dart';
import 'package:general/src/features/family/domain/use_case/family_take_action_use_case.dart';
import 'package:general/src/features/family/domain/use_case/get_all_family_use_case.dart';
import 'package:general/src/features/family/domain/use_case/get_family_member_use_case.dart';
import 'package:general/src/features/family/domain/use_case/get_family_ranking_use_case.dart';
import 'package:general/src/features/family/domain/use_case/get_family_requests_use_case.dart';
import 'package:general/src/features/family/domain/use_case/join_family_use_case.dart';
import 'package:general/src/features/family/domain/use_case/remove_family_user_use_case.dart';
import 'package:general/src/features/family/domain/use_case/report_family_use_case.dart';
import 'package:general/src/features/family/domain/use_case/show_family_use_case.dart';
import 'package:general/src/features/family/presentation/create_family/view/create_family_intro.dart';
import 'package:general/src/features/family/presentation/family_member/bloc/change_user_type/change_user_type_bloc.dart';
import 'package:general/src/features/family/presentation/family_member/bloc/get_family_member/family_member_bloc.dart';
import 'package:general/src/features/family/presentation/family_member/bloc/remove_family_user/family_remove_user_bloc.dart';
import 'package:general/src/features/family/presentation/family_member/view/family_member_page.dart';
import 'package:general/src/features/family/presentation/family_rank/bloc/get_all_family/get_all_family_bloc.dart';
import 'package:general/src/features/family/presentation/family_rank/bloc/get_family_ranking/get_family_ranking_bloc.dart';
import 'package:general/src/features/family/presentation/family_rank/bloc/join_family/join_family_bloc.dart';
import 'package:general/src/features/family/presentation/family_rank/view/family_rank_page.dart';
import 'package:general/src/features/family/presentation/family_request/bloc/family_request_take_action/take_action_bloc.dart';
import 'package:general/src/features/family/presentation/family_request/bloc/family_requests/family_request_bloc.dart';
import 'package:general/src/features/family/presentation/family_request/view/family_requests_page.dart';
import 'package:general/src/features/family/presentation/family_screen/bloc/delete_family/delete_family_bloc.dart';
import 'package:general/src/features/family/presentation/family_screen/bloc/exit_family/exit_family_bloc.dart';
import 'package:general/src/features/family/presentation/family_screen/bloc/show_family/show_family_bloc.dart';
import 'package:general/src/features/family/presentation/family_screen/view/components/delete_family.dart';
import 'package:general/src/features/family/presentation/family_screen/view/family_screen.dart';
import 'package:general/src/features/family/presentation/manger_family/bloc/manager_family_bloc.dart';
import 'package:general/src/features/family/presentation/manger_family/view/manger_family_page.dart';
import 'package:general/src/features/family/family_routes.dart';

class FamilyModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton<BaseFamilyRemoteDataSource>(
      () => FamilyDataSource(dioFactory: di()),
    );
    di.registerLazySingleton<BaseFamilyRepository>(
      () => FamilyRepositoryImp(baseFamilyRemoteDataSource: di()),
    );

    notificationRoutes
      ..register(familyPushRoute)
      ..register(familyJoinRequestPushRoute)
      ..register(familyAcceptedPushRoute)
      ..register(familyLevelUpPushRoute);

    // the families' ranking page, for a screen that shows a card to it: the family owns the page, the caller only
    // asks
    Places.register(
      'family.ranking',
      PlaceEntry(
        id: 'ranking',
        feature: 'families',
        data: {
          'call': (Map<String, Object?> args) async {
            final context = args['context'] as BuildContext?;
            if (context != null) Navigator.pushNamed(context, FamilyRoutes.familyRankPage);
            return <String, Object?>{'ok': context != null};
          },
          // the three families on top of today's ranking, for the podium of a card to the page: each {id, name, image}; empty when the load fails
          'top': () async {
            final result = await di<GetFamilyRankingUC>()('today');
            return result.fold(
              (_) => <Map<String, Object?>>[],
              (r) => [for (final f in (r.data ?? const <FamilyRankModel>[]).take(3)) <String, Object?>{'id': f.id, 'name': f.name, 'image': f.img}],
            );
          },
        },
      ),
    );
    profileMenuEntries.register(familyMenuEntry);
    userProfileSections.register(familyProfileSection);
    identityCards.register(familyIdentityCard);

    // Use cases
    di.registerLazySingleton(() => CreateFamilyUC(baseFamilyRepository: di()));
    di.registerLazySingleton(() => DeleteFamilyUC(baseFamilyRepository: di()));
    di.registerLazySingleton(
        () => GetAllFamilyUseCase(baseFamilyRepository: di()));
    di.registerLazySingleton(
        () => ChangeFamilyUserTypeUC(baseFamilyRepository: di()));
    di.registerLazySingleton(
        () => GetFamilyMemberUC(baseFamilyRepository: di()));
    di.registerLazySingleton(
        () => RemoveFamilyUserUC(baseFamilyRepository: di()));
    di.registerLazySingleton(
        () => GetFamilyRankingUC(baseFamilyRepository: di()));
    di.registerLazySingleton(() => JoinFamilyUC(baseFamilyRepository: di()));
    di.registerLazySingleton(
        () => FamilyTakeActionUC(baseFamilyRepository: di()));
    di.registerLazySingleton(
        () => GetFamilyRequestsUC(baseFamilyRepository: di()));
    di.registerLazySingleton(() => EditFamilyUC(baseFamilyRepository: di()));
    di.registerLazySingleton(() => ExitFamilyUC(baseFamilyRepository: di()));
    di.registerLazySingleton(() => ReportFamilyUC(baseFamilyRepository: di()));
    di.registerLazySingleton(() => ShowFamilyUC(baseFamilyRepository: di()));

    // Blocs
    di.registerLazySingleton<ManagerFamilyBloc>(
        () => ManagerFamilyBloc(createFamilyUseCase: di(), editFamilyUC: di()));
    di.registerLazySingleton(() => DeleteFamilyBloc(deleteFamilyUseCse: di()));
    di.registerLazySingleton(() => GetAllFamilyBloc(getAllFamilyUseCase: di()));
    di.registerLazySingleton(
        () => ChangeUserTypeBloc(changeFamilyUserTypeUC: di()));
    di.registerLazySingleton(() => FamilyMemberBloc(getFamilyMember: di()));
    di.registerLazySingleton(
        () => FamilyRemoveUserBloc(removeFamilyUserUC: di()));
    di.registerLazySingleton(
        () => GetFamilyRankingBloc(getFamilyRankingUseCase: di()));
    di.registerLazySingleton(() => JoinFamilyBloc(joinFamilyUseCase: di()));
    di.registerLazySingleton(() => TakeActionBloc(familyTakeActionUC: di()));
    di.registerLazySingleton(
        () => FamilyRequestBloc(getFamilyRequestsUC: di()));
    di.registerLazySingleton(() => ExitFamilyBloc(exitFamilyUseCase: di()));
    di.registerLazySingleton(() => ShowFamilyBloc(showFamilyUseCase: di()));
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    if (!AppFeatures.isEnabled(familyFeature)) return null;
    switch (settings.name) {
      case FamilyRoutes.familyScreen:
        final id = settings.arguments as String;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => FamilyScreen(familyId: id),
        );

      case FamilyRoutes.createFamilyScreen:
        final createFamilyScreenParam =
            settings.arguments as CreateFamilyParam?;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => ManagerFamilyPage(
            data: createFamilyScreenParam?.data,
          ),
        );

      case FamilyRoutes.createFamilyIntro:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const CreateFamilyIntro(),
        );

      case FamilyRoutes.familyRankPage:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const FamilyRankPage(),
        );

      case FamilyRoutes.familyRequests:
        final id = settings.arguments as String;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => FamilyRequestsPage(id: id),
        );

      case FamilyRoutes.familyMembers:
        final param = settings.arguments as MemberFamilyParam;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => FamilyMemberPage(param: param),
        );

      case FamilyRoutes.deleteScreen:
        final familyId = settings.arguments as String;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => SafeArea(
            child: DeleteScreen(familyId: familyId),
          ),
        );

      default:
        return null;
    }
  }
}

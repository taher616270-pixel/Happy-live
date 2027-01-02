import 'package:general/src/features/invitation/invitation_routes.dart';
import 'package:general/src/features/invitation/invitation_strings.dart';
import 'package:general/src/features/invitation/invitation_user_fields.dart';
import 'package:general/src/features/invitation/invitation_assets.dart';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/widgets/image_widget.dart';
import 'package:general/src/features/invitation/data/data_source/invitation_remote_data_source.dart';
import 'package:general/src/features/invitation/data/repo_imp/invitation_repo_imp.dart';
import 'package:general/src/features/invitation/domain/base_repo/invitation_base_repository.dart';
import 'package:general/src/features/invitation/domain/use_case/add_invitation_code.dart';
import 'package:general/src/features/invitation/domain/use_case/explain_invitation_us.dart';
import 'package:general/src/features/invitation/domain/use_case/extract_invite_coins_us.dart';
import 'package:general/src/features/invitation/domain/use_case/get_invite_user_us.dart';
import 'package:general/src/features/invitation/domain/use_case/get_my_earn_invite.dart';
import 'package:general/src/features/invitation/invitation_deep_link_handler.dart';
import 'package:general/src/features/invitation/presentation/bloc/invite_bloc.dart';
import 'package:general/src/features/invitation/presentation/view/invite_bonus_screen.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/parent_users_screen.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// App-switch slug of the invitation feature.
const String inviteCodeFeature = 'invite_code';

/// Id of the invitation row in the profile menu.
const String inviteCodeMenuEntryId = 'invite_code';

/// The row is drawn only while the app switch is open (the slot gate) AND the
/// server says this user may see it (`show_invite_code`, per user).
final ProfileMenuEntry inviteCodeMenuEntry = ProfileMenuEntry(
  id: inviteCodeMenuEntryId,
  order: 5,
  feature: inviteCodeFeature,
  // Each skin drew the hand-written row here; the row comes back to it.
  spots: {
    ProfileMenuSkin('header_art'): ProfileMenuSpot.first,
    ProfileMenuSkin('classic'): ProfileMenuSpot.before('level'),
    ProfileMenuSkin('grid'): ProfileMenuSpot.after('charge_agency'),
  },
  titleKey: InvitationStrings.invitation,
  iconKey: 'invite_code.menu.icon',
  iconBuilder: (_) => ImageWidget(
    image: InvitationAssets.inviteCode,
    height: 30,
    width: 30,
    boxFit: BoxFit.contain,
  ),
  onTap: (context) => Navigator.pushNamed(context, InvitationRoutes.bonus),
  visible: (_) =>
      GetIt.I<FetchUserDataBloc>().state.userEntity?.showInviteCode == true,
);

/// Invitation codes (slug `invite_code`): the bonus and parent-users screens,
/// the `invitation_code_` deep link, and the profile-menu row. Closing the
/// app switch removes the row, both routes and the link.
class InvitationModule implements FeatureModule, DeepLinkProvider {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton<InvitationRemoteDataSource>(
      () => InvitationRemoteDataSourceImp(dioFactory: di()),
    );
    di.registerLazySingleton<InvitationBaseRepository>(
      () => InvitationRepositoryImp(remoteDataSource: di()),
    );

    di.registerLazySingleton(() => AddInviteCodeUseCase(baseRepository: di()));
    di.registerLazySingleton(
        () => GetMyEarnInviteUseCase(baseRepository: di()));
    di.registerLazySingleton(() => GetInviteUserUseCase(baseRepository: di()));
    di.registerLazySingleton(() => ExplainInviteUseCase(baseRepository: di()));
    di.registerLazySingleton(
        () => ExtractInviteCoinsUseCase(baseRepository: di()));

    di.registerLazySingleton(() => SendInviteBloc(
          getMyEarnInviteUseCase: di(),
          getEarnInviteUserUseCase: di(),
          explainInviteUseCase: di(),
          addInviteCodeUseCase: di(),
          extractInviteCoinsUseCase: di(),
        ));

    profileMenuEntries.register(inviteCodeMenuEntry);
  }

  @override
  List<DeepLinkHandler> get deepLinkHandlers =>
      const [InvitationDeepLinkHandler()];

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    if (!AppFeatures.isEnabled(inviteCodeFeature)) return null;
    switch (settings.name) {
      case InvitationRoutes.bonus:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const InviteBonusScreen(),
        );

      case InvitationRoutes.user:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const ParentUsersScreen(),
        );
    }
    return null;
  }
}

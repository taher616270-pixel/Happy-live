import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/notification_inbox.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/network/network_exceptions.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/profile/social/data/data_source/social_remote_data_source.dart';
import 'package:general/src/features/profile/social/data/repo_imp/social_repository_imp.dart';
import 'package:general/src/features/profile/social/domain/base_repo/social_base_repository.dart';
import 'package:general/src/features/profile/social/domain/use_case/follow_unfollow_use_case.dart';
import 'package:general/src/features/profile/social/domain/use_case/get_friends_or_followers_use_case.dart';
import 'package:general/src/features/profile/social/domain/use_case/get_visitors_usecase.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_bloc.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_make_follow_unfollow/follow_bloc.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/view/page/f_f_f_screen.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/view/page/others_following_screen.dart';
import 'package:general/src/features/profile/social/presentation/social_service.dart';
import 'package:general/src/features/profile/social/friend_requests/friend_requests_screen.dart';
import 'package:general/src/features/profile/social/friend_requests/friend_requests_service.dart';
import 'package:general/src/features/profile/social/social_counters.dart';
import 'package:general/src/features/profile/social/social_notification_routes.dart';
import 'package:general/src/features/profile/social/presentation/blocked_list/blocked_list_screen.dart';
import 'package:general/src/features/profile/social/social_places.dart';
import 'package:general/src/features/profile/social/social_routes.dart';
import 'package:general/src/features/profile/social/social_strings.dart';

/// Follow, friends and profile visitors, the social half of the profile: the follow call, the four lists (following,
/// followers, friends, visitors) and the screen that shows them. The rest of the app reaches it only through the
/// places [socialPlaceEntries] fills.
void registerSocialDependencies(GetIt di) {
  di.registerLazySingleton<SocialRemoteDataSource>(
    () => SocialRemoteDataSourceImp(dioFactory: di()),
  );
  di.registerLazySingleton<SocialBaseRepository>(
    () => SocialRepositoryImp(remoteDataSource: di()),
  );

  di.registerLazySingleton(() => GetVisitorsUc(socialBaseRepository: di()));
  di.registerLazySingleton(() => MakeFollowUseCase(socialBaseRepository: di()));
  di.registerLazySingleton(
    () => MakeUnFollowUseCase(socialBaseRepository: di()),
  );
  di.registerLazySingleton(
    () => GetFriendsOrFollowersUseCase(socialBaseRepository: di()),
  );

  di.registerLazySingleton(
    () => GetFollowerOrFollowingBloc(
      getFriendsOrFollowersUseCase: di(),
      getVisitorsUc: di(),
    ),
  );
  di.registerLazySingleton(
    () => FollowBloc(makeFollowUseCase: di(), makeUnFollowUseCase: di()),
  );

  di.registerLazySingleton<FriendRequestsService>(() => FriendRequestsService(di()));

  di.registerLazySingleton<SocialService>(
    () => SocialService(
      follow: () => di<FollowBloc>(),
      lists: () => di<GetFollowerOrFollowingBloc>(),
      unblock: (userId) async {
        final result = await di<SocialBaseRepository>().unblock(userId: userId);
        return result.fold(
          (l) => (error: NetworkExceptions.getErrorMessage(l), message: ''),
          (r) => (error: null, message: r),
        );
      },
      blocked: () async {
        final result = await di<SocialBaseRepository>().blocked();
        return result.fold(
          (l) => (error: NetworkExceptions.getErrorMessage(l), users: <UserEntity>[]),
          (r) => (error: null, users: r.cast<UserEntity>()),
        );
      },
      isBlocked: (userId) async {
        final result = await di<SocialBaseRepository>().isBlocked(userId: userId);
        return result.fold(
          (l) => (error: NetworkExceptions.getErrorMessage(l), blocked: false),
          (r) => (error: null, blocked: r),
        );
      },
      block: (userId) async {
        final result = await di<SocialBaseRepository>().block(userId: userId);
        return result.fold(
          (l) => (error: NetworkExceptions.getErrorMessage(l), message: ''),
          (r) => (error: null, message: r),
        );
      },
    ),
  );
  for (final (place, entry) in socialPlaceEntries(di<SocialService>(), () => di<FriendRequestsService>())) {
    Places.register(place, entry);
  }

  // the blocked list is the profile's: a row in the settings screen, and a place the rows of other screens ask before they show theirs
  Places.clearPlace(profileBlockedListPlace);
  Places.register(profileBlockedListPlace, const PlaceEntry(id: 'blocked_list', feature: 'profile'));
  settingsEntries.register(SettingsEntry(
    id: 'profile_blocked_list',
    order: 10,
    feature: 'profile',
    group: SettingsGroup.secondary,
    titleKey: SocialStrings.blockedList,
    onTap: (context) => Navigator.of(context).pushNamed(SocialRoutes.blockedList),
  ));

  realtimeEventHandlers.register(
    const RealtimeEventHandler(
      id: 'UnreadCounterIndividual',
      handle: SocialCounters.handleIndividual,
    ),
  );
  notificationRoutes.register(visitProfilePushRoute);
  notificationRoutes.register(followPushRoute);
  notificationRoutes.register(friendRequestPushRoute);
  notificationRoutes.register(friendRequestAcceptedPushRoute);
  inboxRoutes.register(friendRequestInboxRoute());
  inboxRoutes.register(friendRequestAcceptedInboxRoute);
}

Route<dynamic>? generateSocialRoute(RouteSettings settings) {
  switch (settings.name) {
    case SocialRoutes.friendFollowing:
      final numberPage = settings.arguments as int;
      return MaterialPageRoute(
        settings: settings,
        builder: (_) => FFFScreen(index: numberPage),
      );
    case SocialRoutes.blockedList:
      return MaterialPageRoute(settings: settings, builder: (_) => const BlockedListScreen());
    case SocialRoutes.friendRequests:
      return MaterialPageRoute(settings: settings, builder: (_) => const FriendRequestsScreen());
    case SocialRoutes.othersFollowing:
      final userId = settings.arguments as String;
      return MaterialPageRoute(
        settings: settings,
        builder: (_) => OthersFollowingScreen(userId: userId),
      );
  }
  return null;
}

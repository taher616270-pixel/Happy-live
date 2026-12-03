import 'package:general/src/core/base/menu_refresh.dart' show menuRefreshPlace;
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart' show MyDataModel, di;
import 'package:general/src/core/services/notification/push_payload.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/profile/social/friend_requests/friend_requests_service.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_bloc.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_event.dart';

/// The pushes that mean "the people around me changed": a follow, a friendship made, a visit.
const Set<String> socialPushTypes = {'follow', 'visit-profile', 'friend-request', 'friend-request-accepted'};

/// Loads my data and the people lists again. Nothing waits for a realtime message.
void refreshSocial() {
  di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
  if (di.isRegistered<GetFollowerOrFollowingBloc>()) {
    di<GetFollowerOrFollowingBloc>().add(RefreshSocialListsEvent());
  }
}

/// A push that arrives while the app is open: when it is about the people around me, the counts and lists follow at once. The type is
/// `message-type`, which a push for one person writes with its quotes: PushPayload.typeOf reads it either way.
void refreshOnSocialPush(Map<String, dynamic> data) {
  if (!socialPushTypes.contains(PushPayload.typeOf(data[PushPayload.typeKey]))) return;
  refreshSocial();
  if (di.isRegistered<FriendRequestsService>()) di<FriendRequestsService>().refreshAll();
}

/// What the profile puts in the menu page's pull down. The base reloads my data itself; the profile's part is the four people lists.
final PlaceEntry profileRefreshEntry = PlaceEntry(id: 'profile', feature: 'profile', data: {
  'call': (Map<String, Object?> args) async {
    final known = MyDataModel.getInstance().extras.has('number_of_followings');
    if (args['onlyIfUnknown'] == true && known) return const <String, Object?>{'ok': true, 'skipped': true};
    if (di.isRegistered<GetFollowerOrFollowingBloc>()) {
      di<GetFollowerOrFollowingBloc>().add(RefreshSocialListsEvent());
    }
    return const <String, Object?>{'ok': true};
  },
});

void registerSocialRefresh(void Function(void Function(Map<String, dynamic>)) listen) {
  Places.register(menuRefreshPlace, profileRefreshEntry);
  listen(refreshOnSocialPush);
}

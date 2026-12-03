import 'package:easy_localization/easy_localization.dart';
import 'package:general/src/core/base/notification_inbox.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart' show di;
import 'package:general/src/features/layout/notifications/system_messages_source.dart' show SystemMessagesSources;
import 'package:general/src/features/profile/profile_routes.dart';
import 'package:general/src/features/profile/social/friend_requests/friend_requests_service.dart';
import 'package:general/src/features/profile/social/social_strings.dart';
import 'package:general/src/features/profile/user_profile_parameter.dart';
import 'package:general/src/features/profile/social/presentation/social_service.dart' show SocialTab;
import 'package:general/src/features/profile/social/social_routes.dart';

/// "Somebody looked at your profile": opens the visitors list.
final NotificationRoute visitProfilePushRoute = NotificationRoute(
  id: 'visit-profile',
  feature: 'profile',
  open: (nav, data) {
    nav.pushNamed(SocialRoutes.friendFollowing, arguments: SocialTab.visitors.index);
  },
);

/// "Somebody followed you": opens the followers list.
final NotificationRoute followPushRoute = NotificationRoute(
  id: 'follow',
  feature: 'profile',
  open: (nav, data) {
    nav.pushNamed(SocialRoutes.friendFollowing, arguments: SocialTab.followers.index);
  },
);

/// "Somebody sent you a friend request": opens the requests page, where it is accepted or declined.
final NotificationRoute friendRequestPushRoute = NotificationRoute(
  id: 'friend-request',
  feature: 'profile',
  open: (nav, data) {
    nav.pushNamed(SocialRoutes.friendRequests);
  },
);

/// "Somebody accepted your friend request": opens the friends list.
final NotificationRoute friendRequestAcceptedPushRoute = NotificationRoute(
  id: 'friend-request-accepted',
  feature: 'profile',
  open: (nav, data) {
    nav.pushNamed(SocialRoutes.friendFollowing, arguments: SocialTab.friends.index);
  },
);

/// The ids a friend request row carries from the server (`request_id`, `user_id`).
String? _payloadId(InboxItem item, String key) {
  final value = '${item.payload[key] ?? ''}';
  return int.tryParse(value) == null ? null : value;
}

/// The rows already answered here: the buttons stay gone for them (the server may still tag the row until it reloads).
final Set<int> _answeredRequests = <int>{};

Future<ActionOutcome> _answerRequest(
  InboxItem item,
  FriendRequestsService Function() requests,
  Future<FriendOutcome> Function(String userId) answer,
) async {
  final userId = _payloadId(item, 'user_id');
  if (userId == null) return ActionOutcome.failed(SocialStrings.requestNotAvailable.tr());
  final outcome = await answer(userId);
  if (outcome.ok) {
    _answeredRequests.add(item.id);
    return const ActionOutcome.done();
  }
  if (outcome.error != null) return ActionOutcome.failed(outcome.error!);
  // the request is not waiting any more (answered from the friends page, taken back, blocked): the server has already changed this row, so the
  // inbox is asked again and the person is told what became of it, instead of an answer with no reason
  _answeredRequests.add(item.id);
  final relation = await requests().refresh(userId);
  SystemMessagesSources.current.load(showLoading: false);
  return ActionOutcome.failed(
    (relation.state == FriendState.friends ? SocialStrings.requestAccepted : SocialStrings.requestNotAvailable).tr(),
  );
}

/// "Somebody sent you a friend request" in the notifications inbox: a tap opens the requests page, and the row carries Accept and Decline
/// while the request waits.
InboxRoute friendRequestInboxRoute({FriendRequestsService Function()? service}) {
  FriendRequestsService requests() => (service ?? () => di<FriendRequestsService>())();
  bool waiting(InboxItem item) => _payloadId(item, 'request_id') != null && !_answeredRequests.contains(item.id);
  return InboxRoute(
    id: 'profile.friend_request',
    feature: 'profile',
    open: (nav, item) => nav.pushNamed(SocialRoutes.friendRequests),
    actions: [
      InboxAction(
        id: 'accept',
        label: () => SocialStrings.acceptRequest.tr(),
        run: (item) => _answerRequest(item, requests, (userId) => requests().acceptFrom(userId)),
        when: waiting,
      ),
      InboxAction(
        id: 'decline',
        label: () => SocialStrings.declineRequest.tr(),
        run: (item) => _answerRequest(item, requests, (userId) => requests().declineFrom(userId)),
        when: waiting,
      ),
    ],
  );
}

/// "Somebody accepted your friend request" in the inbox: a tap opens his profile.
final InboxRoute friendRequestAcceptedInboxRoute = InboxRoute(
  id: 'profile.friend_request_accepted',
  feature: 'profile',
  open: (nav, item) {
    final userId = _payloadId(item, 'user_id');
    if (userId == null) return;
    nav.pushNamed(ProfileRoutes.userProfile, arguments: UserProfileParameter(userId: userId));
  },
);

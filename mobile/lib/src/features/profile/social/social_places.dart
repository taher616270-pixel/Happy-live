import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/profile/presentation/common/profile_block_flow.dart';
import 'package:general/src/features/profile/social/friend_requests/friend_requests_service.dart';
import 'package:general/src/features/profile/social/presentation/social_service.dart';
import 'package:general/src/features/profile/social/social_routes.dart';

/// Filled while the profile's blocked-list screen is in the app (route `SocialRoutes.blockedList`): a row that opens it asks first.
const String profileBlockedListPlace = 'profile.blocked_list';

/// What the social feature puts in the places the rest of the app reads by key
/// (the app imports nothing of this feature):
///  * `social.follow`    ops `follow` / `unfollow` (`userId`) -> `{ok, error}`
///  * `social.relations` ops `open` (`context`, `tab`: following / followers / friends / visitors)
///                       and `preload_visitors`
///  * `social.blocks`    ops `block` / `unblock` (`userId`) -> `{ok, error, message}`, `list` -> `{ok, error, users}` (`ok: false`: the call failed, keep the list you hold), `blocked` (`userId`) / `unblocked`
///  * `user.block`       THE block of a person by a person (the app has one): ops `confirm` (`context`, `userId`, `leaveScreen`: asks, blocks,
///                       toasts, closes the screen unless `leaveScreen` is false) -> `{ok, blocked}`, `block` / `unblock` (`userId`, no dialog)
///                       -> `{ok, error, message}`, `is_blocked` (`userId`: a block in either direction) -> `{ok, error, blocked}`.
///                       A feature that offers a block button shows it only while `PlaceActions.available('user.block')`.
///  * `social.visitors`  the people who visited me: data `feed`, `loaded`, `count`, `unread` (ints), `unread_changes` (a ValueListenable<int>);
///                       ops `load`, `listen_scroll`, `stop_scroll`, `mark_seen`.
///  * `social.friends`   the friends list: data `feed`, `loaded`; ops `load`, `listen_scroll`, `stop_scroll`. A read through it is another
///                       feature picking a friend, not a person looking at his new friends: it says `refresh`, so the red dot stays
///  * `social.friendship` friend requests (the one place a request lives). Data `relation`: `(String userId) -> ValueListenable<Map>`
///                       `{state: none|friends|sent|received|self, requestId: int?}`, `unseen`: `ValueListenable<int> Function()` (requests to me
///                       not yet seen); ops `send` / `accept` / `decline` / `cancel` (`userId`) -> `{ok, error}`, `refresh` (`userId`),
///                       `open` (`context`: the requests page)
List<(String, PlaceEntry)> socialPlaceEntries(SocialService impl, [FriendRequestsService Function()? requests]) {
  PlaceEntry entry(String id, Future<Map<String, Object?>> Function(Map<String, Object?>) call,
          [Map<String, Object?> data = const {}]) =>
      PlaceEntry(id: 'social', feature: 'profile', data: {'call': call, ...data});

  final follow = entry('follow', (args) async {
    final userId = '${args['userId']}';
    final outcome = args['op'] == 'unfollow' ? await impl.unfollow(userId) : await impl.follow(userId);
    return ActionOutcome.fromAnswer(
            outcome.ok ? {'ok': true} : {'ok': false, 'error': outcome.error})
        .toAnswer();
  });

  final relations = entry('relations', (args) async {
    switch (args['op']) {
      case 'open':
        final tab = SocialTab.values.firstWhere((t) => t.name == args['tab'],
            orElse: () => SocialTab.following);
        impl.openRelations(args['context'] as BuildContext, tab);
      case 'preload_visitors':
        impl.preloadVisitors();
    }
    return const {'ok': true};
  });

  final blocks = entry('blocks', (args) async {
    switch (args['op']) {
      case 'unblock':
        final result = await impl.unblock('${args['userId']}');
        return {'ok': result.error == null, 'error': result.error, 'message': result.message};
      case 'list':
        final blocked = await impl.blocked();
        return {'ok': blocked.error == null, 'error': blocked.error, 'users': blocked.users};
      case 'block':
        final result = await impl.block('${args['userId']}');
        return {'ok': result.error == null, 'error': result.error, 'message': result.message};
      case 'blocked':
        impl.personBlocked('${args['userId']}');
      case 'unblocked':
        impl.personUnblocked();
    }
    return const {'ok': true};
  });

  final userBlock = entry('user.block', (args) async {
    final userId = '${args['userId']}';
    switch (args['op']) {
      case 'confirm':
        final done = await ProfileBlockFlow.confirmAndRun(args['context'] as BuildContext, userId, leaveScreen: args['leaveScreen'] != false);
        return {'ok': true, 'blocked': done};
      case 'block':
        final result = await impl.block(userId);
        if (result.error == null) impl.personBlocked(userId);
        return {'ok': result.error == null, 'error': result.error, 'message': result.message};
      case 'unblock':
        final result = await impl.unblock(userId);
        if (result.error == null) impl.personUnblocked();
        return {'ok': result.error == null, 'error': result.error, 'message': result.message};
      case 'is_blocked':
        final result = await impl.isBlocked(userId);
        return {'ok': result.error == null, 'error': result.error, 'blocked': result.blocked};
    }
    return const {'ok': true};
  });

  final friends = entry('friends', (args) async {
    switch (args['op']) {
      // another feature picks a friend (a chat, a CP, a group): that is not a person looking at his new friends, so the reads
      // and the pages say `refresh` and the red dot of the friends stays
      case 'load':
        impl.loadFriends(
          showLoading: args['showLoading'] == true,
          keyword: '${args['keyword'] ?? ''}',
          refresh: true,
        );
      case 'listen_scroll':
        impl.listenFriendsScroll(refresh: true);
      case 'stop_scroll':
        impl.stopFriendsScroll();
    }
    return const {'ok': true};
  }, {
    'feed': () => impl.friendsFeed,
    'loaded': () => impl.friendsLoaded,
  });

  final visitors = entry('visitors', (args) async {
    switch (args['op']) {
      case 'load':
        impl.loadVisitors(
          showLoading: args['showLoading'] == true,
          keyword: '${args['keyword'] ?? ''}',
        );
      case 'listen_scroll':
        impl.listenVisitorsScroll();
      case 'stop_scroll':
        impl.stopVisitorsScroll();
      case 'mark_seen':
        impl.markVisitorsSeen();
    }
    return const {'ok': true};
  }, {
    'feed': () => impl.visitorsFeed,
    'loaded': () => impl.visitorsLoaded,
    'count': () => impl.visitorsCount,
    'unread': () => impl.visitorsUnread,
    'unread_changes': () => impl.visitorsUnreadChanges,
  });

  // the relation with one person as plain data (state name and request id), so a reader needs none of this feature's types
  final friendshipNotifiers = <String, ValueNotifier<Map<String, Object?>>>{};
  ValueListenable<Map<String, Object?>> relationOf(String userId) {
    final existing = friendshipNotifiers[userId];
    if (existing != null) return existing;
    final source = requests!().relationOf(userId);
    Map<String, Object?> plain() => {'state': source.value.state.name, 'requestId': source.value.requestId};
    final mapped = friendshipNotifiers[userId] = ValueNotifier<Map<String, Object?>>(plain());
    source.addListener(() => mapped.value = plain());
    return mapped;
  }

  final friendship = requests == null
      ? null
      : entry('friendship', (args) async {
          final userId = '${args['userId']}';
          final service = requests();
          switch (args['op']) {
            case 'send':
              final outcome = await service.send(userId);
              return {'ok': outcome.ok, 'error': outcome.error};
            case 'accept':
              final outcome = await service.acceptFrom(userId);
              return {'ok': outcome.ok, 'error': outcome.error};
            case 'decline':
              final outcome = await service.declineFrom(userId);
              return {'ok': outcome.ok, 'error': outcome.error};
            case 'cancel':
              final outcome = await service.cancelTo(userId);
              return {'ok': outcome.ok, 'error': outcome.error};
            case 'refresh':
              await service.refresh(userId);
            case 'open':
              Navigator.pushNamed(args['context'] as BuildContext, SocialRoutes.friendRequests);
          }
          return const {'ok': true};
        }, {
          'relation': relationOf,
          'unseen': () => requests().unseen,
        });

  return [
    ('social.follow', follow),
    ('social.relations', relations),
    ('social.blocks', blocks),
    ('user.block', userBlock),
    ('social.friends', friends),
    ('social.visitors', visitors),
    if (friendship != null) ('social.friendship', friendship),
  ];
}

import 'dart:async';

import 'package:general/src/core/index.dart' show MyDataModel, di;
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/profile/presentation/profile/view/widgets/unread_count_of.dart';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/features/profile/social/follow_outcome.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/constants/extensions.dart';
import 'package:general/src/features/profile/social/social_counters.dart';
import 'package:general/src/features/profile/social/social_routes.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_bloc.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_event.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_state.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_make_follow_unfollow/follow_bloc.dart';

/// The social feature's own service behind its places: the follow call, my
/// friends (a view of the follow lists' state), and the follow screen.
/// The four lists of the follow screen, in the order of the screen's tabs (the
/// index is the route argument of `SocialRoutes.friendFollowing`).
enum SocialTab { following, followers, friends, visitors }

class SocialService {
  SocialService({
    required FollowBloc Function() follow,
    required GetFollowerOrFollowingBloc Function() lists,
    Future<({String? error, String message})> Function(String userId)? block,
    Future<({String? error, String message})> Function(String userId)? unblock,
    Future<({String? error, List<UserEntity> users})> Function()? blocked,
    Future<({String? error, bool blocked})> Function(String userId)? isBlocked,
  })  : _follow = follow,
        _lists = lists,
        _block = block,
        _unblock = unblock,
        _blocked = blocked,
        _isBlocked = isBlocked;

  final FollowBloc Function() _follow;
  final GetFollowerOrFollowingBloc Function() _lists;
  final Future<({String? error, String message})> Function(String userId)? _block;
  final Future<({String? error, String message})> Function(String userId)? _unblock;
  final Future<({String? error, List<UserEntity> users})> Function()? _blocked;
  final Future<({String? error, bool blocked})> Function(String userId)? _isBlocked;

  ValueNotifier<PeopleFeed>? _feed;
  StreamSubscription<GetFollowerOrFollowingState>? _feedSub;
  ValueNotifier<PeopleFeed>? _visitorsFeed;
  StreamSubscription<GetFollowerOrFollowingState>? _visitorsSub;
  ValueNotifier<int>? _visitorsUnread;
  StreamSubscription<Object?>? _unreadSub;

  Future<FollowOutcome> follow(String userId) => _follow().performFollow(userId);

  Future<FollowOutcome> unfollow(String userId) => _follow().performUnfollow(userId);

  /// Blocks [userId] (`relations/block`); [error] is null when it went through.
  Future<({String? error, String message})> block(String userId) async {
    final call = _block;
    if (call == null) return (error: '', message: '');
    return call(userId);
  }

  /// Lifts the block on [userId] (`relations/unblock`); [error] is null when it went through.
  Future<({String? error, String message})> unblock(String userId) async {
    final call = _unblock;
    if (call == null) return (error: '', message: '');
    return call(userId);
  }

  /// The people I blocked here (`relations/blocked`); [error] is the server's words when the call failed (then [users] is empty
  /// and means "unknown", not "nobody").
  Future<({String? error, List<UserEntity> users})> blocked() async =>
      await _blocked?.call() ?? (error: null, users: const <UserEntity>[]);

  /// Whether a block stands between me and [userId] in either direction (`relations/blocked/check`); [error] is set when the
  /// call failed (then [blocked] is false and means "unknown").
  Future<({String? error, bool blocked})> isBlocked(String userId) async =>
      await _isBlocked?.call(userId) ?? (error: null, blocked: false);

  PeopleFeed _feedOf(GetFollowerOrFollowingState s) => PeopleFeed(
        people: s.getFriends,
        request: s.getFriendsRequest,
        message: s.getFriendsMessage,
        scrollController: s.scrollControllerFriends,
      );

  ValueListenable<PeopleFeed> get friendsFeed {
    final existing = _feed;
    if (existing != null) return existing;

    final lists = _lists();
    final feed = ValueNotifier<PeopleFeed>(_feedOf(lists.state));
    _feed = feed;
    _feedSub = lists.stream.listen((s) {
      final now = feed.value;
      if (identical(now.people, s.getFriends) &&
          now.request == s.getFriendsRequest &&
          now.message == s.getFriendsMessage) {
        return;
      }
      feed.value = _feedOf(s);
    });
    return feed;
  }

  bool get friendsLoaded => _lists().state.getFriendsRequest.isLoaded;

  /// The people who visited me, as a feed another feature can draw (`social.visitors`).
  ValueListenable<PeopleFeed> get visitorsFeed {
    final existing = _visitorsFeed;
    if (existing != null) return existing;

    final lists = _lists();
    PeopleFeed feedOf(GetFollowerOrFollowingState s) => PeopleFeed(
          people: s.getVisitors,
          request: s.getVisitorsRequest,
          message: s.getVisitorsMessage,
          scrollController: s.scrollControllerVisitor,
        );
    final feed = ValueNotifier<PeopleFeed>(feedOf(lists.state));
    _visitorsFeed = feed;
    _visitorsSub = lists.stream.listen((s) {
      final now = feed.value;
      if (identical(now.people, s.getVisitors) &&
          now.request == s.getVisitorsRequest &&
          now.message == s.getVisitorsMessage) {
        return;
      }
      feed.value = feedOf(s);
    });
    return feed;
  }

  bool get visitorsLoaded => _lists().state.getVisitorsRequest.isLoaded;

  void loadVisitors({bool showLoading = false, String keyword = ''}) =>
      _lists().add(GetVisitorsEvent(loading: showLoading, keyWord: keyword));

  void listenVisitorsScroll() => _lists().add(AddListenerVisitorsEvent());

  void stopVisitorsScroll() => _lists().add(RemoveListenerVisitorsEvent());

  /// How many people visited me (the server's count on my own data).
  int get visitorsCount => MyDataModel.getInstance().extras.integer('profile_visitors');

  /// How many visits I have not seen yet.
  int get visitorsUnread => unreadCountOf(MyDataModel.getInstance(), 'visitor') ?? 0;

  /// [visitorsUnread] as a listenable, so a row that shows it follows the realtime counter on its own.
  ValueListenable<int> get visitorsUnreadChanges {
    final existing = _visitorsUnread;
    if (existing != null) return existing;
    final notifier = ValueNotifier<int>(visitorsUnread);
    _visitorsUnread = notifier;
    _unreadSub = di<FetchUserDataBloc>().stream.listen((_) {
      final now = visitorsUnread;
      if (notifier.value != now) notifier.value = now;
    });
    return notifier;
  }

  /// The visitors list was seen: the unseen count starts again from zero.
  void markVisitorsSeen() => SocialCounters.readVisitors();

  /// [refresh]: the app reads the friends for another feature's picker, not a person looking at his friends: the server then keeps the
  /// red dot of the friends (`refresh=1`), which only a person opening the list clears.
  void loadFriends({bool showLoading = false, String keyword = '', bool refresh = false}) =>
      _lists().add(GetFriendsEvent(loading: showLoading, keyWord: keyword, refresh: refresh));

  /// [refresh]: the pages after the first say `refresh` too (see [loadFriends]).
  void listenFriendsScroll({bool refresh = false}) => _lists().add(AddListenerFriendsEvent(refresh: refresh));

  void stopFriendsScroll() => _lists().add(RemoveListenerFriendsEvent());

  void openRelations(BuildContext context, SocialTab tab) {
    Navigator.pushNamed(context, SocialRoutes.friendFollowing, arguments: tab.index);
    SocialCounters.read(tab);
  }

  /// The people [userId] follows: all a visitor may open of another person's lists.
  void openOthersFollowing(BuildContext context, String userId) =>
      Navigator.pushNamed(context, SocialRoutes.othersFollowing, arguments: userId);

  void preloadVisitors() =>
      _lists().add(const GetVisitorsEvent(loading: true));

  void personBlocked(String userId) => _lists().add(RemoveUserEvent(userId: userId));

  /// The friends come back after an unblock: the app's own read, which leaves the red dot of the friends where it is.
  void personUnblocked() => _lists().add(const GetFriendsEvent(loading: false, refresh: true));

  /// Tests: stop mirroring the lists.
  @visibleForTesting
  Future<void> dispose() async {
    await _feedSub?.cancel();
    _feedSub = null;
    await _visitorsSub?.cancel();
    _visitorsSub = null;
    _visitorsFeed = null;
    await _unreadSub?.cancel();
    _unreadSub = null;
    _visitorsUnread = null;
    _feed = null;
  }
}

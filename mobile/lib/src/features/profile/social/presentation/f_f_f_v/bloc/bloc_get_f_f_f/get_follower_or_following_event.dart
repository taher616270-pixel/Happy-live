import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_state.dart';

abstract class BaseGetFollowerOrFollowingEvent {
  const BaseGetFollowerOrFollowingEvent();
}

/// The four list events: [refresh] is true when the app asks by itself (RefreshSocialListsEvent) and no person opened the list, so the
/// server keeps the red dot of that list. A list a person opens, scrolls or searches asks without it.
class GetFriendsEvent extends BaseGetFollowerOrFollowingEvent {
  final bool loading;
  final String keyWord;
  final bool refresh;
  const GetFriendsEvent({this.loading=false,this.keyWord='',this.refresh=false});
}

class GetFollowersEvent extends BaseGetFollowerOrFollowingEvent {
  final bool loading;
  final String keyWord;
  final bool refresh;

  const GetFollowersEvent({this.loading=false,this.keyWord='',this.refresh=false});
}

class GetFollowersThemEvent extends BaseGetFollowerOrFollowingEvent {
  final bool loading;
  final String keyWord;
  final bool refresh;

  const GetFollowersThemEvent({this.loading=false,this.keyWord='',this.refresh=false});
}

class GetVisitorsEvent extends BaseGetFollowerOrFollowingEvent {
  final bool loading;
  final String keyWord;
  final bool refresh;
  const GetVisitorsEvent({this.loading=false,this.keyWord='',this.refresh=false});
}

class AddListenerVisitorsEvent extends BaseGetFollowerOrFollowingEvent {
  AddListenerVisitorsEvent();
}

class RemoveListenerVisitorsEvent extends BaseGetFollowerOrFollowingEvent {
  RemoveListenerVisitorsEvent();
}

/// [refresh]: the friends are paged by another feature (a picker of the chat, the CP, the groups), not by a person looking at
/// his friends, so the pages say `refresh` too and the red dot of the friends stays.
class AddListenerFriendsEvent extends BaseGetFollowerOrFollowingEvent {
  final bool refresh;
  AddListenerFriendsEvent({this.refresh = false});
}
class RemoveListenerFriendsEvent extends BaseGetFollowerOrFollowingEvent {
  RemoveListenerFriendsEvent();
}

class AddListenerFollowersEvent extends BaseGetFollowerOrFollowingEvent {
  AddListenerFollowersEvent();
}

class RemoveListenerFollowersEvent extends BaseGetFollowerOrFollowingEvent {
  RemoveListenerFollowersEvent();
}

class AddListenerFollowingEvent extends BaseGetFollowerOrFollowingEvent {
  AddListenerFollowingEvent();
}

class RemoveListenerFollowingEvent extends BaseGetFollowerOrFollowingEvent {
  RemoveListenerFollowingEvent();
}

class MakeFollowLocallyEvent extends BaseGetFollowerOrFollowingEvent {
  final String userId;

  const MakeFollowLocallyEvent({required this.userId});
}

class MakeUnfollowLocallyEvent extends BaseGetFollowerOrFollowingEvent {
  final String userId;

  const MakeUnfollowLocallyEvent({required this.userId});
}

/// The friendship with [userId] ended (its follow rows stay).
class MakeUnfriendLocallyEvent extends BaseGetFollowerOrFollowingEvent {
  final String userId;

  const MakeUnfriendLocallyEvent({required this.userId});
}

class ChangeAppBarTitleEvent extends BaseGetFollowerOrFollowingEvent {
  final String title;

  const ChangeAppBarTitleEvent({
    required this.title,
  });
}
class RemoveUserEvent extends BaseGetFollowerOrFollowingEvent {
  final String userId;

  RemoveUserEvent({required this.userId});
}
/// The follow counts and the lists at one moment: what a change made ahead of the server's answer comes back to when the server says no.
class SocialSnapshot {
  const SocialSnapshot({required this.lists, required this.followings, required this.followers, required this.friends});

  final GetFollowerOrFollowingState lists;
  final int followings;
  final int followers;
  final int friends;
}

class RestoreSocialEvent extends BaseGetFollowerOrFollowingEvent {
  final SocialSnapshot snapshot;

  RestoreSocialEvent(this.snapshot);
}

/// Asks the four lists again from their first page (what a push about a follow or a pull down means).
class RefreshSocialListsEvent extends BaseGetFollowerOrFollowingEvent {
  RefreshSocialListsEvent();
}

/// A screen shows the list [list] (0 following, 1 followers, 2 friends, 3 visitors: the index of the screen, `SocialTab.index`) to a person,
/// or stopped showing it. A refresh asks the list on the screen like an opening, the others as the app's own ask.
class ListOnScreenEvent extends BaseGetFollowerOrFollowingEvent {
  final int list;

  const ListOnScreenEvent(this.list);
}

class ListOffScreenEvent extends BaseGetFollowerOrFollowingEvent {
  final int list;

  const ListOffScreenEvent(this.list);
}

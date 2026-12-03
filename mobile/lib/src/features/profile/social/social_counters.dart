import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart' show SystemMessagesSources;
import 'package:general/src/features/profile/social/presentation/social_service.dart';
import 'package:general/src/features/profile/social/social_unread_counter.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// The per-user unread counters (friends, followings, followers, profile
/// visitors, my bag, system messages) the profile shows. The realtime stream
/// raises them; opening the screen that lists them clears them. Each change
/// is written into the held user and published through the user-data bloc.
abstract final class SocialCounters {
  const SocialCounters._();

  /// The `unread-counter-individual` realtime payload: which counter grew.
  static void handleIndividual(dynamic decoded) {
    if (decoded is! Map) return;
    final data = Map<String, dynamic>.from(decoded);
    if (kDebugMode) {
      Methods.printLog('unread-counter-individual =====> $data');
    }
    switch (data['type']) {
      case 'friend':
        _change((c) => c.withCount('friend', c.count('friend') + 1));
      case 'follow':
        _change((c) => c.withCount('followeds', c.count('followeds') + 1));
      case 'system-messages':
        _change((c) => c.withCount('system_message', c.count('system_message') + 1));
      case 'visit-profile':
        _change((c) => c.withCount('visitor', c.count('visitor') + 1));
      case 'mybag':
        _change((c) => c.withCount('bag', c.count('bag') + 1));
      case 'official-messages':
        // a friend request row of the bell was answered somewhere else: the server changed or removed it, so the open list is read again
        if (data['settled'] == true) SystemMessagesSources.current.load(showLoading: false);
    }
  }

  /// The list of [tab] was opened: its counter starts again from zero. The server names them by what they count: `followeds` the follows
  /// that point at me (the new followers, the dot of the followers card), `followers` the follows I made, `friend`, `visitor`.
  static void read(SocialTab tab) {
    switch (tab) {
      case SocialTab.friends:
        readFriends();
      case SocialTab.following:
        readFollowings();
      case SocialTab.followers:
        readFollowers();
      case SocialTab.visitors:
        readVisitors();
    }
  }

  static void readFriends() => _change((c) => c.withCount('friend', 0));
  static void readFollowings() => _change((c) => c.withCount('followers', 0));
  static void readFollowers() => _change((c) => c.withCount('followeds', 0));
  static void readVisitors() => _change((c) => c.withCount('visitor', 0));

  static void _change(UnreadCounterEntity Function(UnreadCounterEntity) f) {
    final extras = MyDataModel.getInstance().extras;
    final held = unreadCounterField.of(extras);
    if (held != null) {
      MyDataModel.updateInstance(extras: extras.withValue('unread_counter', f(held).counts));
    }
    di<FetchUserDataBloc>()
        .add(UpdateLocalDataEvent(userEntity: MyDataModel.getInstance()));
  }
}

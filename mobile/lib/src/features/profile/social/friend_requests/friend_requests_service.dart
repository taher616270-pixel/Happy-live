import 'package:general/src/core/index.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_bloc.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_event.dart';
import 'package:general/src/features/profile/social/social_end_points.dart';

/// Where two people stand: friends, a request I sent, a request that came to me, or nothing yet.
enum FriendState { unknown, none, friends, sent, received, self }

class FriendRelation {
  const FriendRelation(this.state, [this.requestId]);

  /// Nothing is known yet: the server has not answered (or the answer failed). Nothing is drawn for it, not even "add friend".
  static const FriendRelation unknown = FriendRelation(FriendState.unknown);

  /// The server answered: there is no request between the two.
  static const FriendRelation none = FriendRelation(FriendState.none);

  final FriendState state;

  /// The waiting request ([FriendState.sent] and [FriendState.received] only).
  final int? requestId;

  factory FriendRelation.fromJson(Map<String, dynamic> json) => FriendRelation(
        FriendState.values.where((s) => s.name == json['state']).firstOrNull ?? FriendState.unknown,
        json['request_id'] is int ? json['request_id'] as int : int.tryParse('${json['request_id'] ?? ''}'),
      );
}

class FriendRequestItem {
  const FriendRequestItem({required this.id, required this.user, required this.seen});

  final int id;
  final UserModel user;
  final bool seen;
}

typedef FriendOutcome = ({bool ok, String? error});

/// The friend requests of the signed-in user: send, accept, decline, cancel, the two lists, the unseen number, and the state with
/// one person as a listenable. The one place requests live (the chat shows only a button that calls this through `social.friendship`).
class FriendRequestsService {
  FriendRequestsService(this._dio);

  final DioFactory _dio;
  final Map<String, ValueNotifier<FriendRelation>> _relations = {};

  /// Requests that came to me and I have not looked at.
  final ValueNotifier<int> unseen = ValueNotifier<int>(0);

  /// The state with [userId], kept up to date by this service's own actions; the first ask reads it from the server.
  ValueListenable<FriendRelation> relationOf(String userId) {
    final existing = _relations[userId];
    if (existing != null) return existing;
    final notifier = _relations[userId] = ValueNotifier<FriendRelation>(FriendRelation.unknown);
    refresh(userId);
    return notifier;
  }

  Future<FriendRelation> refresh(String userId) async {
    try {
      final response = await _dio.get(SocialEndPoints.friendRequestStatus(userId));
      final relation = FriendRelation.fromJson(Map<String, dynamic>.from(response.data['data'] as Map));
      _set(userId, relation);
      return relation;
    } catch (_) {
      return _relations[userId]?.value ?? FriendRelation.unknown;
    }
  }

  /// Asks again for every person whose state is held and for the unseen number (a push told that someone answered or asked).
  Future<void> refreshAll() async {
    await Future.wait([for (final id in List.of(_relations.keys)) refresh(id), refreshUnseen()]);
  }

  /// Ends the friendship with [userId]; the follows between the two are not touched. He leaves the friends list at once (and comes back
  /// when the server refuses).
  Future<FriendOutcome> unfriend(String userId) async {
    final lists = di.isRegistered<GetFollowerOrFollowingBloc>() ? di<GetFollowerOrFollowingBloc>() : null;
    final before = lists == null ? null : GetFollowerOrFollowingBloc.snapshotOf(lists.state);
    lists?.add(MakeUnfriendLocallyEvent(userId: userId));
    final outcome = await _act(() => _dio.post(SocialEndPoints.unfriend(userId)), userId);
    if (!outcome.ok && lists != null && before != null) lists.add(RestoreSocialEvent(before));
    return outcome;
  }

  Future<FriendOutcome> send(String userId) =>
      _act(() => _dio.post(SocialEndPoints.friendRequests, data: {'user_id': userId}), userId);

  /// Accepts the request that came from [userId].
  Future<FriendOutcome> acceptFrom(String userId) async {
    final relation = await refresh(userId);
    if (relation.state != FriendState.received) return (ok: false, error: null);
    return _act(() => _dio.post(SocialEndPoints.friendRequestAction(relation.requestId!, 'accept')), userId);
  }

  Future<FriendOutcome> declineFrom(String userId) async {
    final relation = await refresh(userId);
    if (relation.state != FriendState.received) return (ok: false, error: null);
    return _act(() => _dio.post(SocialEndPoints.friendRequestAction(relation.requestId!, 'decline')), userId);
  }

  /// Takes back the request I sent to [userId].
  Future<FriendOutcome> cancelTo(String userId) async {
    final relation = await refresh(userId);
    if (relation.state != FriendState.sent) return (ok: false, error: null);
    return _act(() => _dio.post(SocialEndPoints.friendRequestAction(relation.requestId!, 'cancel')), userId);
  }

  /// Accepts / declines / cancels a request of the page's lists by its id; [userId] is the other person (his state is refreshed).
  Future<FriendOutcome> answer(int requestId, String action, String userId) =>
      _act(() => _dio.post(SocialEndPoints.friendRequestAction(requestId, action)), userId);

  /// One page of the list: [sent] false is "came to me".
  Future<({List<FriendRequestItem> items, int lastPage, String? error})> list({required bool sent, int page = 1}) async {
    try {
      final response = await _dio.get('${SocialEndPoints.friendRequests}?type=${sent ? 'sent' : 'received'}&page=$page');
      final body = Map<String, dynamic>.from(response.data as Map);
      final rows = body['data'];
      final items = rows is List
          ? [
              for (final row in rows)
                if (row is Map && row['user'] is Map)
                  FriendRequestItem(
                    id: parseValue<int>(row['id'], 0),
                    user: UserModel.fromJson(Map<String, dynamic>.from(row['user'] as Map)),
                    seen: row['seen'] == true,
                  ),
            ]
          : <FriendRequestItem>[];
      return (items: items, lastPage: PaginatesModel.fromJson(Map<String, dynamic>.from(body['paginates'] as Map? ?? const {})).lastPage, error: null);
    } catch (error) {
      return (items: const <FriendRequestItem>[], lastPage: 0, error: NetworkExceptions.getErrorMessage(NetworkExceptions.getDioException(error)));
    }
  }

  Future<void> refreshUnseen() async {
    try {
      final response = await _dio.get(SocialEndPoints.friendRequestsUnseen);
      unseen.value = parseValue<int>(response.data['data']?['count'], 0);
    } catch (_) {}
  }

  Future<void> markSeen() async {
    try {
      await _dio.post(SocialEndPoints.friendRequestsSeen);
      unseen.value = 0;
    } catch (_) {}
  }

  Future<FriendOutcome> _act(Future<dynamic> Function() call, String userId) async {
    try {
      await call();
      await refresh(userId);
      await refreshUnseen();
      return (ok: true, error: null);
    } catch (error) {
      await refresh(userId);
      return (ok: false, error: NetworkExceptions.getErrorMessage(NetworkExceptions.getDioException(error)));
    }
  }

  void _set(String userId, FriendRelation relation) {
    final notifier = _relations.putIfAbsent(userId, () => ValueNotifier<FriendRelation>(relation));
    notifier.value = relation;
  }
}

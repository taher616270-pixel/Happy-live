import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/room/engine/use_case/fetch_users_data_uc.dart';
import 'package:general/src/components/utd_stream/users_cache.dart';
import 'package:general/src/core/index.dart';

/// The profiles of [userIds] for a room's people lists and chat: the device cache
/// first, then the backend for what is missing (and cached for next time).
Future<Map<int, UserInRoomModel>> getUsersByIds(
  List<int> userIds, {
  bool forceRefresh = false,
}) async {
  final Map<int, UserInRoomModel> result = {};
  final remainingIds = <int>[];

  for (final id in userIds) {
    final cachedUser = forceRefresh ? null : UsersCache().getUser(id);
    if (cachedUser != null) {
      result[id] = cachedUser;
    } else {
      remainingIds.add(id);
    }
  }

  if (remainingIds.isNotEmpty) {
    // Firestore (room_users) was a middle cache between Hive and the backend.
    // It is disabled on this project and only ever fell through to the backend,
    // so it is removed: go straight from the Hive cache to the authoritative
    // backend /users/details. Instant in-room display comes from the UTD-Stream
    // seat attributes the kit already carries (no extra round-trip).
    final List<int> idsToFetchFromBackend = remainingIds;

    if (idsToFetchFromBackend.isNotEmpty) {
      try {
        // Call the use case directly instead of dispatching a bloc event
        // and waiting on the stream — eliminates the subscription leak,
        // race condition, and potential indefinite hang.
        final apiResult = await di<FetchUsersDataUc>()
            .call(idsToFetchFromBackend.map((e) => e.toString()).toList())
            .timeout(const Duration(seconds: 5));

        switch (apiResult) {
          case Right(value: final response):
            final backendUsers = (response.data ?? [])
                .map((entry) => UserInRoomModel.fromUserEntity(entry))
                .toList();

            for (final data in backendUsers) {
              result[data.id ?? -1] = data;
            }
            await Future.wait(
              backendUsers.map((data) => UsersCache().setUser(data)),
            );
          case Left(value: final error):
            Methods.printLog(
              'Error fetching users from backend: ${NetworkExceptions.getErrorMessage(error)}',
            );
        }
      } catch (e) {
        Methods.printLog('Error fetching users from backend: $e');
      }
    }
  }

  return result;
}


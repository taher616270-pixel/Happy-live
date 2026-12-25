import 'package:general/src/features/room/charisma/charizma_end_points.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/charisma/data/model/charisma_level_model.dart';
import 'package:general/src/features/room/charisma/data/model/charisma_model.dart';

/// The charisma's own calls (start, reset, the seats' totals, the levels).
class CharismaRemoteDataSource {
  CharismaRemoteDataSource([ApiClient? api]) : _api = api ?? ApiClient();

  final ApiClient _api;

  /// The answer, or the failure thrown: the repository turns it into a [Left].
  Future<Response<dynamic>> _answer(ResultFuture<Response<dynamic>> call) async =>
      (await call).fold((failure) => throw failure, (response) => response);

  Future<BaseResponse<Map<String, dynamic>>> startCharisma(
      String roomId) async {
    final body = {'room_id': roomId};
    final response = await _answer(_api.post(CharizmaEndPoints.charisma, data: body));

    return BaseResponse.fromJson(response.data, fromJsonT: (json) => json);
  }

  Future<BaseResponse<Map<String, dynamic>>> resetCharisma(
      {required String roomId, required String ownerId}) async {
    final body = {'room_id': roomId, 'owner_id': ownerId};
    final response = await _answer(_api.post(CharizmaEndPoints.charismaReset, data: body));

    return BaseResponse.fromJson(response.data, fromJsonT: (json) => json);
  }

  Future<BaseResponse<List<CharismaModel>>> getCharismaExtraData(
      String roomId) async {
    final response = await _answer(_api.get(CharizmaEndPoints.getCharismaExtraData(roomId: roomId)));

    if (response.statusCode == 200 && response.data != null) {
      notifyRoomExtraData(response.data?['data'], roomId: roomId);

      // The backend no longer returns a `charisma` block (charisma is now
      // computed client-side and lives in seat state). This call is kept for
      // its lucky-box + super-boom side effects above; the charisma list is
      // always empty and ignored by CharismaBloc.
      return BaseResponse.fromJson(
        response.data,
        fromJsonT: (json) => (json['charisma'] is List)
            ? (json['charisma'] as List)
                .map((element) => CharismaModel.fromJson(element))
                .toList()
            : <CharismaModel>[],
      );
    } else {
      throw Exception("Unexpected response status: ${response.statusCode}");
    }
  }

  Future<List<CharismaLevelModel>> getCharismaLevels() async {
    final response = await _answer(_api.get(CharizmaEndPoints.charismaLevels));

    final List<dynamic> data = response.data['data'] ?? [];
    return data
        .map((e) => CharismaLevelModel.fromJson(e as Map<String, dynamic>))
        .toList();
  }
}

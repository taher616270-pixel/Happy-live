import 'package:general/src/features/live/data/live_admin_parameters.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/live/engine/live_engine_repository.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/engine/models/extra_profile_data_model.dart';
import 'package:general/src/features/live/live_end_points.dart';

/// The broadcast engine's server calls: entering a broadcast and the details
/// of the people the host mentions.
class LiveEngineRepositoryImpl implements LiveEngineRepository {
  LiveEngineRepositoryImpl(this._dio);

  final DioFactory _dio;

  @override
  ResultFuture<BaseResponse<StreamModel>> enterLive(String streamId) {
    return execute<BaseResponse<StreamModel>>(() async {
      final response = await _dio.post(LiveEndPoints.enter(streamId));
      return BaseResponse.fromJson(response.data,
          fromJsonT: (json) => StreamModel.fromJson(json));
    });
  }

  @override
  ResultFuture<BaseResponse<List<UserEntity>>> fetchUsersData(
      {required List<String> userIds}) {
    return execute<BaseResponse<List<UserEntity>>>(() async {
      final response = await _dio.get(LiveEndPoints.usersDetails(userIds));
      return BaseResponse<List<UserEntity>>.fromJson(
        response.data,
        fromJsonT: (json) => (json as List<dynamic>)
            .map<UserEntity>((element) => UserModel.fromJson(element))
            .toList(),
      );
    });
  }

  @override
  ResultFuture<BaseResponse<ExtraProfileDataModel>> fetchExtraProfileData(
      String userId) {
    return execute<BaseResponse<ExtraProfileDataModel>>(() async {
      final response = await _dio.get(LiveEndPoints.extraProfileData,
          queryParameters: {'id': userId});
      return BaseResponse<ExtraProfileDataModel>.fromJson(
        response.data,
        fromJsonT: (json) => ExtraProfileDataModel.fromJson(json),
      );
    });
  }

  /// The people who are admins of the stream [roomId] (`GET live/streams/{stream_id}/admins`; it survives the broadcast
  /// restarting).
  Future<List<UserModel>> admins({required String ownerId, required String roomId}) async {
    try {
      final response = await _dio.get(LiveEndPoints.admins(roomId));
      final data = response.data['data'];
      return List<UserModel>.from((data as List).map((x) => UserModel.fromJson({
            ...x as Map<String, dynamic>,
            'profile': {'image': x['avatar']},
          })));
    } catch (error) {
      throw NetworkExceptions.getDioException(error);
    }
  }

  /// Makes [param.userId] an admin of the stream (with the powers picked); 409 when he already is.
  Future<String> addAdmin(AddStreamAdminParameter param) async {
    try {
      final response = await _dio.post(LiveEndPoints.admins(param.streamId), data: {
        'user_id': param.userId,
        if (param.permissions != null) 'permissions': param.permissions,
      });
      return '${response.data['message'] ?? ''}';
    } catch (error) {
      throw NetworkExceptions.getDioException(error);
    }
  }

  Future<String> removeAdmin(RemoveStreamAdminParameter parameter) async {
    try {
      final response = await _dio.delete(LiveEndPoints.admin(parameter.streamId, parameter.userId ?? ''));
      return '${response.data['message'] ?? ''}';
    } catch (error) {
      throw NetworkExceptions.getDioException(error);
    }
  }

  /// Changes an existing admin's powers (`PATCH live/streams/{stream_id}/admins/{user_id}`).
  Future<void> updateAdminPermissions({
    required String streamId,
    required String userId,
    required List<String>? permissions,
  }) async {
    try {
      await _dio.patch(LiveEndPoints.admin(streamId, userId), data: {'permissions': permissions});
    } catch (error) {
      throw NetworkExceptions.getDioException(error);
    }
  }
}

import 'package:general/src/components/utd_stream/close_effect_model.dart';
import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/data/model/room_top_board_model.dart';

import '../model/extra_profile_data_model.dart';
import '../model/get_games_images_model.dart';
import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/features/room/room_parameters.dart';

class RoomRepositoryImp implements RoomBaseRepository {
  final BaseRoomRemoteDataSource _remote;

  RoomRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<CloseEffectModel>> clearMode(String key) {
    return execute<BaseResponse<CloseEffectModel>>(
        () => _remote.clearMode(key));
  }

  @override
  ResultFuture<BaseResponse<EnterRoomModel>> enterRoom(
      EnterRoomParameter parameter) {
    return execute<BaseResponse<EnterRoomModel>>(
      () => _remote.enterRoom(
        roomId: parameter.roomId,
        roomPassword: parameter.roomPassword,
        ignorePassword: parameter.ignoreRoomPassword,
      ),
    );
  }

  @override
  ResultFuture<BaseResponse<GetConfigKeyModel>> fetchConfigKey(
      GetConfigKeyPram getConfigKeyPram) {
    return execute<BaseResponse<GetConfigKeyModel>>(
        () => _remote.fetchConfigKey(getConfigKeyPram));
  }

  @override
  ResultFuture<BaseResponse<String>> blockComments(
      BlockCommentsParameter param) {
    return execute<BaseResponse<String>>(() => _remote.blockComments(param));
  }

  @override
  ResultFuture<BaseResponse<EnterRoomModel>> updateRoom(
      {required ParameterUpdate parameterUpdate}) {
    return execute<BaseResponse<EnterRoomModel>>(
        () => _remote.updateRoom(parameterUpdate: parameterUpdate));
  }

  @override
  ResultFuture<BaseResponse<UserModel>> fetchUserData(
      {required String userId, Map<String, String>? query}) {
    return execute<BaseResponse<UserModel>>(
        () => _remote.fetchUserData(userId: userId, query: query));
  }

  @override
  ResultFuture<BaseResponse<RoomTopBoardModel>> fetchTopInRoom(
      TopParameterInRoom topParameter) {
    return execute<BaseResponse<RoomTopBoardModel>>(
        () => _remote.fetchTopInRoom(topParameter));
  }

  @override
  ResultFuture<String> removePassRoom(String roomId) async {
    return execute<String>(() => _remote.removePasswordRoom(roomId));
  }

  @override
  ResultFuture<BaseResponse<ExtraProfileDataModel>> fetchExtraProfileData(
      String userId) async {
    return execute<BaseResponse<ExtraProfileDataModel>>(
        () => _remote.fetchExtraProfileData(userId));
  }

  @override
  ResultFuture<BaseResponse<bool>> checkAdminOwner(
      CheckAdminOwnerParam param) async {
    return execute<BaseResponse<bool>>(() => _remote.checkAdminOwner(param));
  }

  @override
  ResultFuture<String> lockComments(
      LockCommentsParameter lockCommentsParameter) {
    return execute<String>(() => _remote.lockComments(lockCommentsParameter));
  }

  @override
  ResultFuture<String> unLockComments(
      LockCommentsParameter lockCommentsParameter) {
    return execute<String>(() => _remote.unLockComments(lockCommentsParameter));
  }

  @override
  ResultFuture<BaseResponse<SvgaDataModel>> fetchGamesImages(int type) {
    return execute<BaseResponse<SvgaDataModel>>(
        () => _remote.fetchGamesImages(type));
  }

  @override
  ResultFuture<BaseResponse<CreatePaidRoomModel>> getCreatePaidRoom() {
    return execute<BaseResponse<CreatePaidRoomModel>>(
        () => _remote.getCreatePaidRoom());
  }

  @override
  ResultFuture<Map<String, String>> getPreSignedUrl(File reel) {
    return execute<Map<String, String>>(
      () => _remote.getPreSignedUrl(reel),
    );
  }

  @override
  ResultFuture<BaseResponse<String>> notifyBackend(UploadSongParam param) {
    return execute<BaseResponse<String>>(
      () => _remote.notifyBackend(param),
    );
  }

  @override
  ResultFuture<int> uploadFileToStorage(UploadSongParam param) {
    return execute<int>(
      () => _remote.uploadFileToStorage(param),
    );
  }

  @override
  ResultFuture<BaseResponse<String>> deleteSong(int songId) {
    return execute<BaseResponse<String>>(() => _remote.deleteSong(songId));
  }

  @override
  ResultFuture<BaseResponse<List<MusicModel>>> getMusic() {
    return execute<BaseResponse<List<MusicModel>>>(() => _remote.getMusic());
  }

  @override
  ResultFuture<BaseResponse<List<MusicModel>>> getMyMusic() {
    return execute<BaseResponse<List<MusicModel>>>(() => _remote.getMyMusic());
  }

  @override
  ResultFuture<BaseResponse<List<UserModel>>> fetchUsersData(
      {required List<String> userIds}) {
    return execute<BaseResponse<List<UserModel>>>(
        () => _remote.fetchUsersData(userIds: userIds));
  }

}

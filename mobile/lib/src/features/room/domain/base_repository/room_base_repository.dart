import 'dart:io';
import 'package:general/src/features/room/engine/room_core_repository.dart';
import 'package:general/src/components/utd_stream/close_effect_model.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/data/model/get_games_images_model.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/data/model/room_top_board_model.dart';
import '../../data/model/extra_profile_data_model.dart';
import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/features/room/room_parameters.dart';

abstract class RoomBaseRepository implements RoomCoreRepository {
  @override
  ResultFuture<BaseResponse<EnterRoomModel>> enterRoom(
    EnterRoomParameter parameter,
  );

  ResultFuture<BaseResponse<CloseEffectModel>> clearMode(String key);

  ResultFuture<BaseResponse<String>> deleteSong(int songId);

  ResultFuture<BaseResponse<GetConfigKeyModel>> fetchConfigKey(
    GetConfigKeyPram getConfigKeyPram,
  );

  ResultFuture<BaseResponse<String>> blockComments(
    BlockCommentsParameter param,
  );
  ResultFuture<BaseResponse<EnterRoomModel>> updateRoom({
    required ParameterUpdate parameterUpdate,
  });
  ResultFuture<BaseResponse<UserModel>> fetchUserData({
    required String userId,
    Map<String, String>? query,
  });
  ResultFuture<BaseResponse<RoomTopBoardModel>> fetchTopInRoom(
    TopParameterInRoom topParameter,
  );

  @override
  ResultFuture<String> lockComments(
    LockCommentsParameter lockCommentsParameter,
  );
  @override
  ResultFuture<String> unLockComments(
      LockCommentsParameter lockCommentsParameter);
  @override
  ResultFuture<String> removePassRoom(String roomId);

  ResultFuture<BaseResponse<ExtraProfileDataModel>> fetchExtraProfileData(
    String userId,
  );

  ResultFuture<BaseResponse<bool>> checkAdminOwner(CheckAdminOwnerParam param);

  ResultFuture<BaseResponse<SvgaDataModel>> fetchGamesImages(int type);

  ResultFuture<BaseResponse<CreatePaidRoomModel>> getCreatePaidRoom();
  ResultFuture<Map<String, String>> getPreSignedUrl(File reel);

  ResultFuture<int> uploadFileToStorage(
    UploadSongParam param,
  );

  ResultFuture<BaseResponse<String>> notifyBackend(
    UploadSongParam param,
  );

  ResultFuture<BaseResponse<List<MusicModel>>> getMusic();

  ResultFuture<BaseResponse<List<MusicModel>>> getMyMusic();
  @override
  ResultFuture<BaseResponse<List<UserModel>>> fetchUsersData({
    required List<String> userIds,
  });

}

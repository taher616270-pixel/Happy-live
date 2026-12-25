import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/charisma/data/model/charisma_level_model.dart';
import 'package:general/src/features/room/charisma/data/model/charisma_model.dart';
import 'package:general/src/features/room/charisma/data/charisma_remote_data_source.dart';
import 'package:general/src/features/room/charisma/domain/charisma_repository.dart';
import 'package:general/src/features/room/charisma/charizma_params.dart';

class CharismaRepositoryImp implements CharismaRepository {
  final CharismaRemoteDataSource _remote;

  CharismaRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<Map<String, dynamic>>> startCharisma(
      String roomId) async {
    return execute<BaseResponse<Map<String, dynamic>>>(
        () => _remote.startCharisma(roomId));
  }

  @override
  ResultFuture<BaseResponse<Map<String, dynamic>>> resetCharisma(
      ResetCharismaParam param) async {
    return execute<BaseResponse<Map<String, dynamic>>>(() =>
        _remote.resetCharisma(roomId: param.roomId, ownerId: param.ownerId));
  }

  @override
  ResultFuture<BaseResponse<List<CharismaModel>>> getCharismaExtraData(
      String roomId) async {
    return execute<BaseResponse<List<CharismaModel>>>(
        () => _remote.getCharismaExtraData(roomId));
  }

  @override
  Future<List<CharismaLevelModel>> getCharismaLevels() async {
    return _remote.getCharismaLevels();
  }
}

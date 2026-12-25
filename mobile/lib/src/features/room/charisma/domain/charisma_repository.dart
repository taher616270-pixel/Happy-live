import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/charisma/data/model/charisma_level_model.dart';
import 'package:general/src/features/room/charisma/data/model/charisma_model.dart';
import 'package:general/src/features/room/charisma/charizma_params.dart';

abstract class CharismaRepository {
  ResultFuture<BaseResponse<Map<String, dynamic>>> startCharisma(
    String roomId,
  );
  ResultFuture<BaseResponse<Map<String, dynamic>>> resetCharisma(
    ResetCharismaParam param,
  );
  ResultFuture<BaseResponse<List<CharismaModel>>> getCharismaExtraData(
    String roomId,
  );
  Future<List<CharismaLevelModel>> getCharismaLevels(
  );
}

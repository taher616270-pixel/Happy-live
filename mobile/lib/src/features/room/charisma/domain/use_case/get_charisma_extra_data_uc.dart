import 'package:general/src/features/room/charisma/data/model/charisma_model.dart';
import 'package:general/src/features/room/charisma/domain/charisma_repository.dart';
import 'package:general/src/core/index.dart';

class GetCharismaExtraDataUC extends UseCaseWithParams<BaseResponse<List<CharismaModel>>,String>{
  final CharismaRepository _repo;

  GetCharismaExtraDataUC( this._repo);

  @override
  ResultFuture<BaseResponse<List<CharismaModel>>> call(String params) async {
    return  _repo.getCharismaExtraData(params);
  }
}

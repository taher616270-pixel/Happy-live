import 'package:general/src/features/live/engine/live_engine_repository.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/core/index.dart';

class EnterLiveUC extends UseCaseWithParams<BaseResponse<StreamModel>, String> {
  final LiveEngineRepository _repo;

  EnterLiveUC( this._repo);

  @override
  ResultFuture<BaseResponse<StreamModel>> call(String streamId) async {
    final result = await _repo.enterLive(streamId);
    return result;
  }
}

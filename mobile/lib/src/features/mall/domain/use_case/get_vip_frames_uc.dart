import 'package:general/src/features/mall/data/model/vip_frames_model.dart';
import 'package:general/src/features/mall/domain/repository/bag_repository.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/base/base_use_case.dart';

class GetVipFramesUc extends  UseCaseWithoutParams<BaseResponse<List<VipFramesModel>>>  {
  final BaseBagRepository _repo;

  GetVipFramesUc(this._repo);

  @override
  ResultFuture<BaseResponse<List<VipFramesModel>>>  call() async {
    final result = await _repo.getVipFrames();
    return result;
  }
}

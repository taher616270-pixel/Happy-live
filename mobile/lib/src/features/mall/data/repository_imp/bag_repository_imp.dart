import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/data/model/user_intro_model.dart';
import 'package:general/src/features/mall/data/model/vip_frames_model.dart';
import 'package:general/src/features/mall/data/model/wabbles_model.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/features/mall/bag_params.dart';
import 'package:general/src/features/mall/bag_item_parameters.dart';

class BagRepositoryImp extends BaseBagRepository {
  final BaseBagRemoteDataSource _remote;
  BagRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<List<MyBagModel>>> fetchMyBag({required type}) {
    return execute<BaseResponse<List<MyBagModel>>>(
        () => _remote.fetchMyBag(type: type));
  }

  @override
  ResultFuture<BaseResponse<int>> unUsedBagItem({required UseUnUseBagItemParam param}) {
    return execute<BaseResponse<int>>(() => _remote.unUsedBagItem(param: param));
  }

  @override
  ResultFuture<BaseResponse<int>> usedMyBagItem({required UseUnUseBagItemParam param}) {
    return execute<BaseResponse<int>>(() => _remote.usedMyBagItem(param: param));
  }

  @override
  ResultFuture<BaseResponse<String>> sendItemFromBag({required SendBagParam param}) {
    return execute<BaseResponse<String>>(() => _remote.sendItemFromBag(param: param));
  }

  @override
  ResultFuture<BaseResponse<List<UserIntroModel>>> getUserIntro({required String userId}) {
    return execute<BaseResponse<List<UserIntroModel>>>(
        () => _remote.getUserIntro(userId: userId));
  }

  @override
  ResultFuture<BaseResponse<List<VipFramesModel>>> getVipFrames() {
    return execute<BaseResponse<List<VipFramesModel>>>(
        () => _remote.getVipFrames());
  }

  @override
  ResultFuture<List<WabblesModel>> getWabbles() {
    return execute<List<WabblesModel>>(() => _remote.getWabbles());
  }
}

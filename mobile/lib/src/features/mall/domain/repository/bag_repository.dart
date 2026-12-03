import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/data/model/user_intro_model.dart';
import 'package:general/src/features/mall/data/model/vip_frames_model.dart';
import 'package:general/src/features/mall/data/model/wabbles_model.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/features/mall/bag_params.dart';
import 'package:general/src/features/mall/bag_item_parameters.dart';

abstract class BaseBagRepository {
  ResultFuture<BaseResponse<List<MyBagModel>>> fetchMyBag({
    required String type,
  });
  ResultFuture<BaseResponse<int>> usedMyBagItem({required UseUnUseBagItemParam param});
  ResultFuture<BaseResponse<int>> unUsedBagItem({required UseUnUseBagItemParam param});
  ResultFuture<BaseResponse<String>> sendItemFromBag({required SendBagParam param});
  ResultFuture<BaseResponse<List<UserIntroModel>>> getUserIntro({required String userId});
  ResultFuture<BaseResponse<List<VipFramesModel>>> getVipFrames();
  ResultFuture<List<WabblesModel>> getWabbles();
}

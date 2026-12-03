import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gift_supporters_model.dart';
import 'package:general/src/features/gift/gift_end_points.dart';

/// The people who sent a user the most gifts, for the supporters block of his profile.
class GiftSupportersRemote {
  GiftSupportersRemote(this.dioFactory);

  final DioFactory dioFactory;

  Future<BaseResponse<GiftSupportersModel>> fetch(String userId) async {
    final response = await dioFactory.get(GiftEndPoints.supporters(userId));
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => GiftSupportersModel.fromJson(json),
    );
  }
}

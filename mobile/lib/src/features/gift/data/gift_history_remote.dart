import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/received_item_model.dart';
import 'package:general/src/features/gift/gift_end_points.dart';

/// The gifts a user sent, for the honor tab of their profile.
class GiftHistoryRemote {
  GiftHistoryRemote(this.dioFactory);

  final DioFactory dioFactory;

  Future<BaseResponse<List<ReceivedItemModel>>> fetch(String userId) async {
    final response = await dioFactory.get(GiftEndPoints.history(userId));
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => ReceivedItemModel.fromJson(element, itemKey: 'gift'))
          .toList(),
    );
  }
}

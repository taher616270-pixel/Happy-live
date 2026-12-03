import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/data/model/coins_model.dart';

abstract class PaymentBaseRepository {
  ResultFuture<BaseResponse<List<PaymentGatewayModel>>> getCoins(String? type);

  ResultFuture<BaseResponse<String>> buyCoins({
    required String method,
    required String productId,
    required String idempotencyKey,
  });

  ResultFuture<BaseResponse<String>> redirectPaymentLink(
      String link);

}

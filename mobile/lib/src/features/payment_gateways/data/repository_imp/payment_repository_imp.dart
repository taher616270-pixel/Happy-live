import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/data/model/coins_model.dart';
import 'package:general/src/features/payment_gateways/data/remotely_data_source/payment_remotely_data_source.dart';
import 'package:general/src/features/payment_gateways/domain/base_repo/payment_base_repo.dart';

class PaymentRepositoryImp extends PaymentBaseRepository {
  final BasePaymentRemotelyDataSource basePaymentRemotelyDataSource;

  PaymentRepositoryImp({required this.basePaymentRemotelyDataSource});

  @override
  ResultFuture<BaseResponse<List<PaymentGatewayModel>>> getCoins(String? type) async {
    return execute<BaseResponse<List<PaymentGatewayModel>>>(
      () => basePaymentRemotelyDataSource.getCoins(type),
    );
  }

  @override
  ResultFuture<BaseResponse<String>> buyCoins({
    required String productId,
    required String method,
    required String idempotencyKey,
  }) async {
    return execute<BaseResponse<String>>(
      () => basePaymentRemotelyDataSource.buyCoins(
          productId: productId,
          method: method,
          idempotencyKey: idempotencyKey),
    );
  }

  @override
  ResultFuture<BaseResponse<String>> redirectPaymentLink(
      String link) async {
    return execute<BaseResponse<String>>(
      () => basePaymentRemotelyDataSource.redirectPaymentLink(
          link),
    );
  }
}

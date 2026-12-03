import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/domain/base_repo/payment_base_repo.dart';

class BuyCoinsUseCase extends UseCaseWithParams<BaseResponse<String>, BuyCoinsParam> {
  final PaymentBaseRepository paymentBaseRepository;

  BuyCoinsUseCase({required this.paymentBaseRepository});

  @override
  ResultFuture <BaseResponse<String>> call(BuyCoinsParam params) async{
    final result = paymentBaseRepository.buyCoins(
      method: params.method,
      productId: params.productId,
      idempotencyKey: params.idempotencyKey,
    );
    return result;
  }
}

class BuyCoinsParam extends Equatable {
  final String method, productId;

  /// a#91 (Maryam's 2nd review) — one key per tap, generated at construction.
  final String idempotencyKey;

  BuyCoinsParam({
    this.method = '',
    this.productId = '',
    String? idempotencyKey,
  }) : idempotencyKey = idempotencyKey ?? IdempotencyKey.generate();

  @override
  List<Object?> get props => [method, productId];
}
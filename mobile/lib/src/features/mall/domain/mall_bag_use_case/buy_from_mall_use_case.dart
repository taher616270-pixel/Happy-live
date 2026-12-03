import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';

/// a#91 — [idempotencyKey] is minted once per tap at the Event layer
/// (BuyItemEvent) and carried through unchanged; this use case never
/// generates or stores one itself.
typedef BuyFromMallParams = ({
  String id,
  String idempotencyKey,
});

class BuyFromMallUseCase
    extends UseCaseWithParams<BaseResponse<String>, BuyFromMallParams> {
  final BaseMallMyBagRepository mallBagBaseRepository;

  const BuyFromMallUseCase({required this.mallBagBaseRepository});

  @override
  ResultFuture<BaseResponse<String>> call(BuyFromMallParams params) {
    return mallBagBaseRepository.buyItemFromMall(
      id: params.id,
      idempotencyKey: params.idempotencyKey,
    );
  }
}

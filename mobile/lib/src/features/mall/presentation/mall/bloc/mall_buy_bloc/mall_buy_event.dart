part of'mall_buy_bloc.dart';

abstract class MallBuyEvent extends Equatable {
  const MallBuyEvent();

  @override
  List<Object> get props => [];
}

class BuyItemEvent extends MallBuyEvent {
  final String idItem;

  /// The price the user confirmed; a refusal is judged against it.
  final int? price;

  /// a#91 (Maryam's 2nd review) — one key per tap, generated here.
  final String idempotencyKey;

  BuyItemEvent({
    required this.idItem,
    this.price,
    String? idempotencyKey,
  }) : idempotencyKey = idempotencyKey ?? IdempotencyKey.generate();
}

/// A purchase of a kind that has its own endpoint (a registered kind): [StoreKind.buy] of [wareType] makes the request.
class BuyKindItemEvent extends MallBuyEvent {
  final int wareType;
  final String idItem;
  final int? price;

  /// a#91 (Maryam's 2nd review) — one key per tap, generated here.
  final String idempotencyKey;

  BuyKindItemEvent({
    required this.wareType,
    required this.idItem,
    this.price,
    String? idempotencyKey,
  }) : idempotencyKey = idempotencyKey ?? IdempotencyKey.generate();
}

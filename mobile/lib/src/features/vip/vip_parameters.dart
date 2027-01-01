import 'package:equatable/equatable.dart';

class BuyVipParameter extends Equatable {
  final String type;
  final String vipId;
  final String? toUserId;

  /// a#91/a#120 (Maryam's 3rd review) — generated once per tap, at the
  /// UI/Event layer (BuyVipEvent / SendVipEvent), never here. `required`
  /// rather than nullable: an optional field that's silently absent for one
  /// caller (useVip — not a charge, carries no EnsureIdempotentCharge
  /// middleware, the key is never actually sent as a header there) is how
  /// a caller that SHOULD populate it can quietly forget to, with no
  /// compiler warning. useVip's call site now mints one anyway; it is
  /// simply never read. Not part of [props]: it identifies THIS attempt, it
  /// does not distinguish one purchase intent from another.
  final String idempotencyKey;

  const BuyVipParameter({
    required this.type,
    this.toUserId,
    required this.vipId,
    required this.idempotencyKey,
  });

  @override
  List<Object?> get props => [type, vipId];
}

class NavigateVipParameter extends Equatable {
  final int? index;
  final int? vip;

  const NavigateVipParameter({this.index, this.vip});

  @override
  List<Object?> get props => [index, vip];
}

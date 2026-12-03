import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'package:equatable/equatable.dart';
import 'package:general/src/core/entities/user_entity.dart';

class SendMallParam extends Equatable {
  final String itemId, userId;

  /// a#91 (Maryam's 2nd review) — one key per tap, generated at construction.
  final String idempotencyKey;

  SendMallParam({
    this.itemId = '',
    this.userId = '',
    String? idempotencyKey,
  }) : idempotencyKey = idempotencyKey ?? IdempotencyKey.generate();

  /// A gift goes by the small id (users.id) of the person picked, never by the number drawn on his name (the public ID).
  factory SendMallParam.to(String itemId, UserEntity user) => SendMallParam(itemId: itemId, userId: user.id?.toString() ?? '');

  @override
  List<Object?> get props => [itemId, userId];
}

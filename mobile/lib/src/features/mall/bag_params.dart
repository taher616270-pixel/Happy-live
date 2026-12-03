
import 'package:general/src/core/index.dart';

class SendBagParam extends Equatable {
  final String itemId, userId, targetId;

  const SendBagParam({
    this.itemId = '',
    this.userId = '',
    this.targetId = '',
  });

  @override
  List<Object?> get props => [itemId, userId, targetId];
}

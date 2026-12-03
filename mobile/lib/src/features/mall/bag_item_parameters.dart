import 'package:general/src/core/index.dart';

class UseUnUseBagItemParam extends Equatable {
  final String? itemId;
  final String? type;
  final bool? isUsed;

  const UseUnUseBagItemParam({this.isUsed, this.itemId, this.type});

  @override
  List<Object?> get props => [isUsed, itemId, type];
}
